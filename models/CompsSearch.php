<?php

namespace app\models;

use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use \app\helpers\QueryHelper;
use app\helpers\SoftwareVersionFilter;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * CompsSearch represents the model behind the search form of `app\models\Comps`.
 */
class CompsSearch extends Comps
{
	/** Только карточка ПО задаёт контекст конкретного продукта. */
	public const SCENARIO_INSTALLATIONS = 'installations';
	public $places_id;
	public $services_ids;
	/** @var string Поиск по названию сегмента, включая названия из цифр. */
	public $segmentName = '';
	/** @var int|string|null Точный отбор по ID для старых ссылок. */
	public $segmentId;
	public $responsibleName;
	// Это скалярные фильтры. Одноимённые связи Comps обращаются к БД даже для пустой формы.
	public $soft_ids;
	public $softHits_ids;
	public $linkedSoft_ids;
	public $ids;
	public $vm_uuid;
	public $arm_state;
	public $versionFormat;
	public $versionConditions = [];
	public $installedVersion;
	/** @var string Подстрока имени тега в колонке списка ОС. */
	public $tagName = '';
	private array $versionsByHost = [];
	private array $tagsByHost = [];

	/** Готовит теги установок продукта для всей страницы одним набором запросов. */
	public function loadVersionTags(array $ids): void
	{
		foreach ($ids as $id) $this->versionsByHost[$id] = $this->tagsByHost[$id] = [];
		$hits = SoftHits::find()->select(['id','comp_id','version'])
			->where(['soft_id'=>$this->linkedSoft_ids,'comp_id'=>$ids])->with('tags')->orderBy('id')->all();
		foreach ($hits as $hit) {
			if ($hit->version !== '') $this->versionsByHost[$hit->comp_id][] = $hit->version;
			foreach ($hit->tags as $tag) {
				if (!$tag->archived) $this->tagsByHost[$hit->comp_id][$tag->id][$hit->version] = $tag;
			}
		}
	}

	/** Возвращает уникальные теги и версии для вывода статусов. */
	public function versionTags(int $compId, ?array &$versions=null): array
	{
		if (!isset($this->tagsByHost[$compId])) $this->loadVersionTags([$compId]);
		$tags = $versions = [];
		foreach ($this->tagsByHost[$compId] as $tagId=>$byVersion) {
			$tags[$tagId] = reset($byVersion);
			$versions[$tagId] = array_keys($byVersion);
		}
		return $tags;
	}

	/** Показывает все версии найденного продукта на ОС. */
	public function versionLabel(int $compId): string
	{
		if (!isset($this->versionsByHost[$compId])) {
			$this->versionsByHost[$compId] = SoftHits::find()->select('version')
				->where(['soft_id'=>$this->linkedSoft_ids,'comp_id'=>$compId])->andWhere(['<>','version',''])->orderBy('id')->column();
		}
		return $this->versionsByHost[$compId] ? implode(', ', $this->versionsByHost[$compId]) : 'Версия неизвестна';
	}

	/** Ищет по тем же трём видам объектов, что и колонка. Статусы решений на отбор не влияют. */
	private function filterByTag(ActiveQuery $query): void
	{
		$name = trim($this->tagName ?? '');
		if ($name === '') return;
		$tags = Tags::find()->select('id')->where(['archived'=>0])
			->andWhere(QueryHelper::querySearchString('tags.name', $name));
		$hits = SoftHits::taggedQuery()->select('h.comp_id')->andWhere(['t.id'=>$tags]);
		$services = Services::effectiveTagLinks()->select('model_id')->andWhere(['tag_id'=>$tags]);
		$departments = OrgStruct::effectiveTagLinks()->select('model_id')->andWhere(['tag_id'=>$tags]);
		$hosts = (new Query())->select('comps_id')->from('comps_in_services')->where(['services_id'=>$services]);
		$users = (new Query())->select('u.id')->from(['u'=>'users'])
			->innerJoin(['d'=>'org_struct'],'d.hr_id=u.Orgeh AND d.org_id=u.org_id')->where(['d.id'=>$departments]);
		$arms = (new Query())->select('id')->from('techs')->where(['user_id'=>$users]);
		$query->andWhere(['or',['comps.id'=>$hits],['comps.id'=>$hosts],['comps.user_id'=>$users],['comps.arm_id'=>$arms]]);
	}

	/** Отбирает ОС по ФИО вычисленного ответственного до подсчёта строк и пагинации. */
	private function filterResponsible(ActiveQuery $query): void
	{
		$matches = QueryHelper::stringMatcher(trim($this->responsibleName));
		// Применяем остальные фильтры, но загружаем все сервисы каждой найденной ОС для расчёта ответственного.
		$candidateIds = (clone $query)->select('comps.id');
		$candidates = Comps::find()->select(['id', 'user_id', 'arm_id'])
			->where(['id' => $candidateIds])
			->with(['user', 'services.responsible', 'services.infrastructureResponsible', 'arm.managementService.responsible']);
		$ids = [];
		foreach ($candidates->each() as $comp) {
			if ($matches($comp->responsible->Ename ?? '')) $ids[] = $comp->id;
		}
		$query->andWhere(['comps.id' => $ids]);
	}

	/** Ограничивает выборку ОС по сервисам, собственным адресам и действующим пробросам. */
	private function filterBySegment(ActiveQuery $query): void
	{
		// В старой ссылке ID и введённое название должны относиться к одному сегменту.
		$name = trim($this->segmentName);
		$condition = $this->segmentId ? ['segments.id' => $this->segmentId] : [];
		if ($name !== '') $condition = ['and', $condition, QueryHelper::querySearchString('segments.name', $name)];
		if (!$condition) return;

		// Одно условие для сегментов сетей, входящих пробросов и сервисов.
		$segmentIps = (new Query())->select('net_ips.id')->from('net_ips')
			->innerJoin('networks', 'networks.id = net_ips.networks_id')
			->innerJoin('segments', 'segments.id = networks.segments_id')
			->where($condition);

		// В первом запросе адреса подходящих сегментов остаются в SQL. Далее обходим только назначения пробросов.
		$entryIps = $segmentIps;
		$forwardIps = $forwardComps = [];
		while ($forwards = Aces::findForwardsFrom($entryIps, Aces::FORWARD_STATUS_WITH)) {
			$nextIps = $compIds = $techIds = [];
			foreach ($forwards as $forward) {
				$acl = $forward->acl;
				if (!$acl) continue;
				if ($acl->ip) $nextIps[$acl->ips_id] = $acl->ips_id;
				if ($acl->comp) $compIds[$acl->comps_id] = $acl->comps_id;
				if ($acl->tech) $techIds[$acl->techs_id] = $acl->techs_id;
			}
			// Проброс на узел виден у всех его адресов. ОС без IP также попадает в результат.
			$forwardComps += $compIds;
			foreach (['ips_in_comps' => ['comps_id', $compIds], 'ips_in_techs' => ['techs_id', $techIds]] as $table => [$field, $ids]) {
				if (!$ids) continue;
				$ips = (new Query())->select('net_ips.id')->from($table)
					->innerJoin('net_ips', "net_ips.id = $table.ips_id")->where(["$table.$field" => $ids])->column();
				foreach ($ips as $id) $nextIps[$id] = $id;
			}
			// Общий участок цепочки и цикл продолжаем только при появлении нового адреса.
			$entryIps = array_diff_key($nextIps, $forwardIps);
			$forwardIps += $entryIps;
		}

		$byIp = (new Query())->select('comps_id')->from('ips_in_comps')
			->where(['or', ['ips_id' => $segmentIps], ['ips_id' => $forwardIps]]);
		$query->andWhere(['or', ['comps.id' => $byIp], ['comps.id' => $forwardComps],
			['comps.id' => self::compsByServiceSegment($condition)]]);
	}

	/** Выбирает ОС сервисов, у которых ближайший по иерархии сегмент подходит под фильтр. */
	private static function compsByServiceSegment(array $condition): Query
	{
		// Граница наследования совпадает с подготовкой сегментов в Comps::loadSegments().
		$services=Services::inheritedLinkIds('segment',$condition);
		return (new Query())->select('comps_in_services.comps_id')->from('comps_in_services')
			->where(['in','comps_in_services.services_id',$services]);
	}

	/** Сначала проверяет все условия на одной версии, затем отбирает ОС до пагинации. */
	private function filterInstallations($query): void
	{
		$formats = Yii::$app->params['soft.version_formats'];
		$format = $formats[$this->versionFormat ?? ''] ?? null;
		$conditions = $this->versionConditions[$this->versionFormat ?? ''] ?? [];
		if ($this->versionFormat && (!$format || !is_array($conditions))) {
			$this->addError('versionFormat', 'Неизвестный формат или неверные условия.');
		} elseif ($format && ($error = SoftwareVersionFilter::error($format, $conditions))) {
			$this->addError('versionFormat', $error);
		}
		if ($this->hasErrors()) {
			$query->andWhere('0=1');
			return;
		}
		$exact = trim((string)$this->installedVersion);
		$this->versionsByHost = $this->tagsByHost = [];
		if (!$format && $exact === '') return;
		$rows = (new Query())->from(['h'=>'soft_hits'])->select('h.comp_id')
			->where(['h.soft_id'=>$this->linkedSoft_ids])->andWhere(['<>','h.version',''])
			->andFilterWhere(['h.version'=>$exact]);
		if (!$format) {
			$query->andWhere(['comps.id'=>$rows]);
			return;
		}
		// Только сравнения с учётом формата требуют разбора версии в PHP.
		$rows->innerJoin('comps','comps.id=h.comp_id')->addSelect(['h.version','comps.os']);
		$matched = [];
		foreach ($rows->each() as $row) {
			if (SoftwareVersionFilter::matches($row['version'], $format, $conditions, $row['os'] ?? '')) {
				$matched[$row['comp_id']] = true;
			}
		}
		$query->andWhere(['comps.id'=>array_keys($matched)]);
	}

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
			['responsibleName', 'string'],
			[['tagName','segmentName'], 'string', 'skipOnEmpty' => false],
			['segmentId', 'integer', 'min' => 1],
			['versionConditions','safe','on'=>self::SCENARIO_INSTALLATIONS],
			[['ids','arm_state'],'each','rule'=>['integer']],
            [['id', 'domain_id','soft_ids','linkedSoft_ids','softHits_ids'], 'integer'],
			[['versionFormat','installedVersion'], 'string', 'max'=>512,'on'=>self::SCENARIO_INSTALLATIONS],
            [[
				'name',
				'os',
				'raw_hw',
				'raw_soft',
				'raw_version',
				'comment',
				'updated_at',
				'arm_id',
				'arm_state',
				'ip',
				'mac',
				'places_id',
				'archived',
				'services_ids',
				'ignore_hw',
				'vm_uuid'
			], 'safe'],
			['mac', 'filter', 'filter' => function ($value) {
				$macs=explode("\n",$value??'');
				foreach ($macs as $i=>$mac) {
					$macs[$i]=preg_replace('/[^0-9a-f]/', '', mb_strtolower($mac));
				}
				return implode("\n",$macs);
			}],
        ];
    }

    /**
     * @inheritdoc
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     *
     * @return ActiveDataProvider
     */
    public function search($params)
    {
        $query = Comps::find()
			// Коллекции для вывода читаем после выбора страницы. Они не участвуют в подсчёте ОС.
			->with([
				'services.tags','user.orgStruct.tags','arm.user.orgStruct.tags',
				'arm.place','arm.state.marker','platform','domain','sandbox',
				'soft','softHits','netIps.network.segment.marker',
			]);

		$sort=[
			'attributes'=>QueryHelper::stableSortAttributes([
				'ip'=>'comps.ip',
				'mac'=>'comps.mac',
				'os'=>'comps.os',
				'name'=>'comps.name',
				'raw_version'=>'comps.raw_version',
				'arm_id'=>'CONCAT(ifnull(techs.num,""),ifnull(platforms.name,""))',
				'services_ids'=>'service_order.sort_name',
				'comp_ip'=>'comps.ip',
				'user_id'=>'users.Ename',
				'departments_id'=>'org_struct.name',
				'user_position'=>'users.doljnost',
				'places_id'=>'getplacepath(techs.places_id)',
				'updated_at'=>'comps.updated_at',
			],'comps.id'),
		];

		$this->load($params);
		if ($this->validate()) {
			$this->applyFilters($query);
		} elseif ($this->linkedSoft_ids || $this->segmentName !== '' || ($this->segmentId !== null && $this->segmentId !== '')) {
			// При ошибке на карточке ПО или в фильтре сегмента не показываем посторонние ОС.
			$query->andWhere('0=1');
		}

		// В том числе при ошибке ввода каждая ОС занимает одно место независимо от АРМ и числа программ.
		$totalCount=(clone $query)->count('distinct(comps.id)');
		$provider=new ActiveDataProvider([
			'query'=>$query->groupBy('comps.id'),
			'totalCount'=>$totalCount,
			'pagination'=>['pageSize'=>Yii::$app->request->get('per-page',100)],
			'sort'=>$sort,
		]);
		// Фильтр может совпасть с одним сервисом. Ключ сортировки берём из всей коллекции ОС.
		$direction=$provider->sort->getAttributeOrder('services_ids');
		if ($direction!==null) {
			$names=(new Query())->select([
				'comps_in_services.comps_id',
				'sort_name'=>$direction===SORT_ASC ? 'MIN(services.name)' : 'MAX(services.name)',
			])->from('comps_in_services')
				->innerJoin('services','services.id = comps_in_services.services_id')
				->groupBy('comps_in_services.comps_id');
			// Один ключ на ОС. LEFT JOIN сохраняет и ОС без сервисов.
			$query->leftJoin(['service_order'=>$names],'service_order.comps_id = comps.id');
		}
		QueryHelper::joinForSort($provider,[
			'arm_id'=>['arm','platform'],'places_id'=>'arm',
			'user_id'=>'arm.user','user_position'=>'arm.user','departments_id'=>'arm.user.orgStruct',
		]);
		return $provider;
	}

	/** Применяет прошедшие валидацию фильтры к выборке ОС до подсчёта и пагинации. */
	private function applyFilters(ActiveQuery $query): void
	{
		QueryHelper::joinForFilter($query,$this,[
			'arm_state'=>'arm.state','name'=>['domain','sandbox'],'arm_id'=>['arm','platform'],
			'services_ids'=>'services','places_id'=>'arm.place','soft_ids'=>'soft',
			'softHits_ids'=>'softHits','linkedSoft_ids'=>['soft','softHits'],
		]);
		if (!$this->archived) {
			$query->andWhere(['not',['comps.archived'=>1]]);
		}

        $query
			->andFilterWhere(['comps.id'=>$this->ids])
			->andFilterWhere(['tech_states.id'=>$this->arm_state])
			->andFilterWhere(QueryHelper::querySearchString('concat(IFNULL(domains.name,""),"\\\\",comps.name,IFNULL(sandboxes.suffix,""))', $this->name))
            ->andFilterWhere(QueryHelper::querySearchString('comps.raw_version', $this->raw_version))
			->andFilterWhere(QueryHelper::querySearchString('comps.ip', $this->ip))
            ->andFilterWhere(QueryHelper::querySearchString([
            	'AND/OR',
				'IFNULL(techs.num,"")','IFNULL(platforms.name,"")', 'IFNULL(platforms.search_text,"")'],
				$this->arm_id
			))
			// В присоединённых таблицах тоже есть comment. Фильтр относится к карточке ОС.
			->andFilterWhere(QueryHelper::querySearchString('comps.comment', $this->comment))
			->andFilterWhere(QueryHelper::querySearchString('comps.external_links', $this->vm_uuid))
			->andFilterWhere(QueryHelper::querySearchString(
				[
					'AND/OR',
					'IFNULL(services.name,"")', 'IFNULL(services.search_text,"")', 'IFNULL(services.description,"")'
				],
				$this->services_ids
			))
			->andFilterWhere(QueryHelper::querySearchString('getplacepath({{places}}.id)', $this->places_id))
			->andFilterWhere(['or',
				QueryHelper::querySearchString('comps.os', $this->os),
				QueryHelper::querySearchString('comps.raw_soft', $this->os),
				QueryHelper::querySearchString('comps.raw_hw', $this->os),
			])
			->andFilterWhere(QueryHelper::querySearchString('comps.raw_hw', $this->raw_hw))
			->andFilterWhere(QueryHelper::querySearchNumberOrDate('comps.updated_at',$this->updated_at))
			->andFilterWhere(['soft.id'=>$this->soft_ids])
			->andFilterWhere(['comps.ignore_hw'=>$this->ignore_hw])
			->andFilterWhere(['installed_soft.id'=>$this->softHits_ids])
			->andFilterWhere(['or',
				['installed_soft.id'=>$this->linkedSoft_ids],
				['soft.id'=>$this->linkedSoft_ids]
			])
		;

		//поиск MAC: обычный LIKE (частичный/точный) ИЛИ вхождение в сохранённый
		//диапазон MAC (issue #120)
		if (strlen((string)$this->mac)) {
			$macLike=QueryHelper::querySearchString('comps.mac', $this->mac);
			$macRange=\app\helpers\MacsHelper::rangeMemberCondition(['comps.mac'], $this->mac);
			$query->andWhere($macRange ? ['or',$macLike,$macRange] : $macLike);
		}

		if ($this->scenario === self::SCENARIO_INSTALLATIONS && $this->linkedSoft_ids) $this->filterInstallations($query);
		$this->filterBySegment($query);
		$this->filterByTag($query);
		if (trim((string)$this->responsibleName) !== '') $this->filterResponsible($query);
	}
}
