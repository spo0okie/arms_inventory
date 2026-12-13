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
	/** @var int|string|null Выбранный сегмент в фильтре списка ОС. */
	public $segmentId;
	public $responsibleName;
	public $linkedSoft_ids;
	public $ids;
	public $vm_uuid;
	public $arm_state;
	public $versionFormat;
	public $versionConditions = [];
	public $installedVersion;
	private array $packagesByHost = [];
	private array $osByHost = [];

	/** Собирает уникальные теги установок выбранного продукта на ОС. */
	public function versionTags(int $compId, array $rules): array
	{
		return SoftVersionTagRule::matchingTags($rules, $this->packagesByHost[$compId] ?? [], $this->osByHost[$compId] ?? '');
	}

	/** Различные версии пакетов выбранного продукта на одной ОС. */
	public function versionLabel(int $compId): string
	{
		$versions = array_unique(array_column($this->packagesByHost[$compId] ?? [], 'version'));
		return $versions ? implode(', ', $versions) : 'Версия неизвестна';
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
		$segmentId = (int)$this->segmentId;
		$segmentIps = (new Query())->select('net_ips.id')->from('net_ips')
			->innerJoin('networks', 'networks.id = net_ips.networks_id')
			->innerJoin('segments', 'segments.id = networks.segments_id')
			->where(['segments.id' => $segmentId]);

		// В первом запросе адреса сегмента остаются в SQL. Далее обходим только назначения пробросов.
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
			['comps.id' => self::compsByServiceSegment($segmentId)]]);
	}

	/** Выбирает ОС сервисов, для которых выбранный сегмент является ближайшим по иерархии. */
	private static function compsByServiceSegment(int $segmentId): Query
	{
		$assigned = (new Query())->select('services.id')->from('services')
			->innerJoin('segments', 'segments.id = services.segment_id')->where(['segments.id' => $segmentId]);
		$inherited = (new Query())->select('child.id')->from(['child' => 'services'])
			->innerJoin('segment_services', 'segment_services.id = child.parent_id')
			// Как в segmentRecursive, устаревшая ссылка на удалённый сегмент не прерывает наследование.
			->leftJoin('segments', 'segments.id = child.segment_id')->where(['segments.id' => null]);

		// Собственный сегмент прерывает наследование. UNION защищает от повторного обхода.
		return (new Query())->select('comps_in_services.comps_id')->from('comps_in_services')
			->innerJoin('segment_services', 'segment_services.id = comps_in_services.services_id')
			->withQuery($assigned->union($inherited), 'segment_services', true);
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
		$matched = [];
		$rows = (new Query())->from('soft_hits')->innerJoin('comps','comps.id = soft_hits.comp_id')
			->select(['soft_hits.comp_id','soft_hits.hits','comps.os'])
			->where(['soft_hits.soft_id'=>$this->linkedSoft_ids])->andWhere(['not',['soft_hits.hits'=>null]])->all();
		foreach ($rows as $row) {
			$data = json_decode($row['hits'], true);
			$id = $row['comp_id'];
			$this->osByHost[$id] = $row['os'] ?? '';
			$this->packagesByHost[$id] = $data['packages'] ?? [];
			foreach ($this->packagesByHost[$id] as $package) {
				$version = $package['version'];
				if ($exact !== '' && $exact !== $version) continue;
				if ($format && !SoftwareVersionFilter::matches($version, $format, $conditions, $this->osByHost[$id])) continue;
				$matched[] = $id;
				break;
			}
		}
		if ($exact !== '' || $format) $query->andWhere(['comps.id'=>$matched]);
	}

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
			['responsibleName', 'string'],
			['segmentId', 'integer', 'min' => 1],
			['versionConditions','safe','on'=>self::SCENARIO_INSTALLATIONS],
			[['ids','arm_state'],'each','rule'=>['integer']],
            [['id', 'domain_id','soft_ids','linkedSoft_ids','softHits_ids'], 'integer'],
			[['versionFormat','installedVersion'], 'string', 'max'=>255,'on'=>self::SCENARIO_INSTALLATIONS],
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
		ManufacturersDict::initCache();
        $query = Comps::find()
			// Загружаем источники тегов сразу для всей страницы списка.
			->with(['services.tags', 'user.orgStruct.tags', 'arm.user.orgStruct.tags'])
			->joinWith([
				'arm.place',
				'arm.user',
				//.marker состояния/сегмента — жадная загрузка цветовых маркеров (issue #141)
				'arm.state.marker',
				'platform',
				'domain',
				'soft',
				'softHits',
				'netIps.network.segment.marker',
				'services.maintenanceReqs',
				'maintenanceReqs',
				'sandbox'
			]);

        // add conditions that should always apply here
		$sort=[
			'attributes'=>[
				//'num',
				'ip',
				'mac',
				'os',
				'name',
				'raw_version',
				'arm_id'=>[
					'asc'=>['CONCAT(ifnull(techs.num,""),ifnull(platforms.name,""))'=>SORT_ASC],
					'desc'=>['CONCAT(ifnull(techs.num,""),ifnull(platforms.name,""))'=>SORT_DESC],
				],
				'services_ids'=>[
					'asc'=>['services.name'=>SORT_ASC],
					'desc'=>['services.name'=>SORT_DESC],
				],
				'comp_ip'=>[
					'asc'=>['comps.ip'=>SORT_ASC],
					'desc'=>['comps.ip'=>SORT_DESC],
				],
				'user_id'=>[
					'asc'=>['users.Ename'=>SORT_ASC],
					'desc'=>['users.Ename'=>SORT_DESC],
				],
				'departments_id'=>[
					'asc'=>['org_struct.name'=>SORT_ASC],
					'desc'=>['org_struct.name'=>SORT_DESC],
				],
				'user_position'=>[
					'asc'=>['users.doljnost'=>SORT_ASC],
					'desc'=>['users.doljnost'=>SORT_DESC],
				],
				'places_id'=>[
					'asc'=>['getplacepath(techs.places_id)'=>SORT_ASC],
					'desc'=>['getplacepath(techs.places_id)'=>SORT_DESC],
				],
				'updated_at'
			]
		];

        $this->load($params);

        if (!$this->validate()) {
			// При ошибке ввода сохраняем ограничение выборки на карточке ПО и при поиске сегмента.
			if ($this->linkedSoft_ids || ($this->segmentId !== null && $this->segmentId !== '')) $query->andWhere('0=1');
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            //var_dump($this->errors);
			return new ActiveDataProvider([
				'query' => $query,
				'totalCount' => $query->count('distinct(techs.id)'),
				'pagination' => ['pageSize' => Yii::$app->request->get('per-page',100),],
				'sort'=> $sort,
			]);
        }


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
			/*->andFilterWhere(['or',
				QueryHelper::querySearchString('services.name', $this->services_ids),
				QueryHelper::querySearchString('services.search_text',$this->services_ids),
				QueryHelper::querySearchString( 'services.description', $this->services_ids),
			])*/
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
		if ($this->segmentId !== null && $this->segmentId !== '') {
			$this->filterBySegment($query);
		}
		if (trim((string)$this->responsibleName) !== '') $this->filterResponsible($query);
		$totalQuery=clone $query;

		$provider=new ActiveDataProvider([
			'query' => $query->groupBy('comps.id'),
			'totalCount' => $totalQuery->count('distinct(comps.id)'),
			'pagination' => ['pageSize' => Yii::$app->request->get('per-page',100),],
			'sort'=> $sort,
		]);
		// Подразделение берём у того же сотрудника АРМ, что и должность.
		QueryHelper::joinForSort($provider,['departments_id'=>'arm.user.orgStruct']);
		return $provider;
	}
}
