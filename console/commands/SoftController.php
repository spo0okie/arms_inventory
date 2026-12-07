<?php
/**
 * @link http://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license http://www.yiiframework.com/license/
 */

namespace app\console\commands;

use app\models\Comps;
use app\models\Soft;
use app\models\SwList;
use yii\console\Controller;
use yii\console\Exception;
use yii\console\ExitCode;
use yii\db\Query;
use yii\db\Transaction;

/**
 * Консольный контроллер для управления записями программного обеспечения (Soft).
 *
 * Использование:
 *   yii soft/resave
 */
class SoftController extends Controller
{
	/** @var string Для записи укажите --apply=1. */
	public $apply = '0';

	/** @var bool Показывать фрагмент отпечатка и его байты при ошибке JSON. */
	public $debug = false;

	/** Связи, которые нужно разобрать до удаления определения ПО. */
	private const LINKS = [
		'passports' => ['soft_in_comps', 'soft_id', 'comp_id'],
		'licenses' => ['soft_in_lics', 'soft_id', 'lics_id'],
		'lists' => ['soft_in_lists', 'soft_id', 'list_id'],
		'parents' => ['soft_components', 'component_id', 'parent_id'],
		'components' => ['soft_components', 'parent_id', 'component_id'],
		'version_rules' => ['soft_version_tag_rule_products', 'soft_id', 'rule_id'],
		'scans' => ['scans', 'soft_id', 'id'],
		'pending_rescans' => ['comps_rescan_queue', 'soft_id', 'comps_id'],
	];

	/** Разрешает запись только для команд переноса и удаления. */
	public function options($actionID)
	{
		$options = parent::options($actionID);
		if (in_array($actionID, ['export-catalog', 'move-passports', 'delete-duplicate'], true)) $options[] = 'debug';
		if (in_array($actionID, ['move-passports', 'delete-duplicate'], true)) $options[] = 'apply';
		return $options;
	}

	/** Выгружает в новый JSON-файл каталог, связи и число ОС с фактическим обнаружением. */
	public function actionExportCatalog(string $file): int
	{
		$cards = Soft::getDb()->transaction(function () {
			$cards = (new Query())->select(['soft.*', 'manufacturer'=>'manufacturers.name'])
				->from('soft')->leftJoin('manufacturers', 'manufacturers.id = soft.manufacturers_id')
				->orderBy('soft.id')->indexBy('id')->all();
			foreach ($cards as &$card) {
				$card['signature'] = $this->signature($card, $card['manufacturer']);
				$card['links_by_type'] = array_fill_keys(array_keys(self::LINKS), []);
				$card['detected_count'] = 0;
			}
			unset($card);
			foreach (self::LINKS as $type => [$table, $owner, $related]) {
				$rows = $this->catalogLinks($type)->select([$owner, $related])->distinct()->orderBy([$owner=>SORT_ASC, $related=>SORT_ASC]);
				foreach ($rows->each() as $row) {
					if (isset($cards[$row[$owner]])) $cards[$row[$owner]]['links_by_type'][$type][] = (int)$row[$related];
				}
			}
			// В статистику обнаружений входят только действующие ОС.
			$skipped = 0;
			foreach (Comps::find()->select(['id','raw_soft'])->where(Comps::notArchivedCondition())->asArray()->each() as $os) {
				$list = $this->recognize($os['raw_soft'], $os['id'], null, false);
				if ($list === null) {
					$skipped++;
					continue;
				}
				foreach (array_keys($list->items) as $id) $cards[$id]['detected_count']++;
			}
			// Признак полноты нужен и при разборе файла отдельно от вывода консоли.
			foreach ($cards as &$card) $card['detected_count_complete'] = $skipped === 0;
			unset($card);
			if ($skipped) $this->stderr("Число обнаружений неполное. Пропущено отпечатков: $skipped.\n");
			return array_values($cards);
		}, Transaction::REPEATABLE_READ);
		$json = json_encode($cards, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
		// Ранее снятую выгрузку (в том числе исходный soft.json) сохраняем.
		$stream = fopen($file, 'xb');
		if (!$stream) throw new Exception("Не удалось создать файл $file.");
		try {
			if (fwrite($stream, $json) !== strlen($json) || !fflush($stream)) throw new Exception("Ошибка записи $file.");
		} catch (\Throwable $error) {
			fclose($stream);
			unlink($file);
			throw $error;
		}
		fclose($stream);
		$this->stdout('Выгружено карточек ПО: '.count($cards)."\n");
		return ExitCode::OK;
	}

	/** Проверяет перенос паспортов X на Y. С --apply сохраняет изменения. */
	public function actionMovePassports(int $source, int $target): int
	{
		return $this->processDuplicate($source, $target, false);
	}

	/** Проверяет удаление X с замещением обнаружений на Y. С --apply удаляет X. */
	public function actionDeleteDuplicate(int $source, int $target, string $sourceSignature, string $targetSignature, string $linkPlan = '{}'): int
	{
		$plan = json_decode($linkPlan, true, 16, JSON_THROW_ON_ERROR);
		if (!is_array($plan) || array_diff(array_keys($plan), ['licenses','lists','components'])) {
			throw new Exception('План переноса может содержать лицензии, списки ПО и существующие связи компонентов.');
		}
		return $this->processDuplicate($source, $target, true, $sourceSignature, $targetSignature, $plan);
	}

	/** Связывает решение об удалении с конкретными определениями из выгрузки. */
	private function signature(array $attributes, ?string $manufacturer): string
	{
		// В выгрузке присутствует дополнительная колонка с именем вендора.
		unset($attributes['manufacturer']);
		ksort($attributes);
		return hash('sha256', json_encode([$manufacturer, $attributes], JSON_THROW_ON_ERROR));
	}

	/** Читает фактические установки из отпечатка, при необходимости моделируя каталог без X. */
	private function recognize(?string $raw, int $compId, ?int $excluded = null, bool $strict = true): ?SwList
	{
		$list = new SwList($excluded);
		if ($raw !== null && $raw !== '' && !$list->loadRaw($raw)) {
			$message = "Не удалось разобрать отпечаток ОС $compId: ".json_last_error_msg()
				.' (байт: '.strlen($raw).', SHA-256: '.hash('sha256', $raw).').';
			if ($this->debug) $message .= "\n".$this->fingerprintDebug($raw);
			if ($strict) throw new Exception($message);
			$this->stderr($message."\n");
			return null;
		}
		return $list;
	}

	/** Показывает контекст ошибки JSON, включая невидимые символы и исходные байты. */
	private function fingerprintDebug(string $raw): string
	{
		$db = Soft::getDb();
		$offset = null;
		try {
			// PHP сообщает тип ошибки. Парсер MariaDB также указывает позицию в байтах.
			$db->createCommand('SELECT JSON_LENGTH(:json)', [':json'=>'['.$raw.']'])->queryScalar();
			foreach ($db->createCommand('SHOW WARNINGS')->queryAll() as $warning) {
				if (preg_match('/\b(\d+)\s*$/', $warning['Message'], $match)) {
					// Нумерация MariaDB с единицы, перед raw_soft добавлена открывающая скобка.
					$offset = min(strlen($raw), max(0, (int)$match[1] - 2));
					break;
				}
			}
		} catch (\yii\db\Exception $error) {
			// Диагностика не должна прерывать выгрузку при недоступности SHOW WARNINGS.
		}
		if ($offset === null) {
			return 'Позиция не определена. Начало: '.$this->debugBytes(substr($raw, 0, 40))
				."\nКонец: ".$this->debugBytes(substr($raw, -40));
		}
		$start = max(0, $offset - 32);
		$byte = $offset === strlen($raw) ? 'конец отпечатка' : strtoupper(bin2hex($raw[$offset]));
		return "Позиция парсера в raw_soft: $offset (смещение в байтах от нуля), байт: $byte."
			."\nФрагмент со смещения $start: ".$this->debugBytes(substr($raw, $start, $offset - $start + 33));
	}

	/** Экранирует управляющие символы при выводе фрагмента и сохраняет точные байты в HEX. */
	private function debugBytes(string $fragment): string
	{
		return json_encode($fragment, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
			.' HEX: '.strtoupper(implode(' ', str_split(bin2hex($fragment), 2)));
	}

	/** Исключает архивные ОС из паспортов и очереди при выгрузке и проверке дублей. */
	private function catalogLinks(string $type): Query
	{
		[$table, , $related] = self::LINKS[$type];
		$query = (new Query())->from($table);
		if (in_array($type, ['passports', 'pending_rescans'], true)) {
			$query->andWhere(['not in', $related, Comps::find()->select('id')->where(['archived'=>1])]);
		}
		return $query;
	}

	/** Проверяет актуальные связи и обрабатывает одну пару целиком в транзакции. */
	private function processDuplicate(int $source, int $target, bool $delete, ?string $sourceSignature = null, ?string $targetSignature = null, array $plan = []): int
	{
		if ($source < 1 || $target < 1 || $source === $target) throw new Exception('Укажите два разных положительных ID.');
		if (!in_array((string)$this->apply, ['0','1'], true)) throw new Exception('Допустимые значения --apply: 0 или 1.');
		$db = Soft::getDb();
		// Предпросмотр читает снимок. При переносе читаем актуальную ОС под блокировкой непосредственно перед записью.
		$isolation = Transaction::REPEATABLE_READ;
		$move = $this->apply && !$delete;
		if ($this->apply) $isolation = $move ? Transaction::READ_COMMITTED : Transaction::SERIALIZABLE;
		$restoreLists = [];
		$addedListRows = [];
		$process = function () use ($source, $target, $delete, $sourceSignature, $targetSignature, $move, $db, $plan, &$restoreLists, &$addedListRows) {
			if ($move) {
				// Обе карточки должны оставаться доступными до фиксации всей пары.
				$db->createCommand('SELECT id FROM soft WHERE id IN (:x, :y) ORDER BY id LOCK IN SHARE MODE',
					[':x'=>$source, ':y'=>$target])->queryColumn();
			}
			$old = Soft::findOne($source);
			$new = Soft::findOne($target);
			if (!$old || !$new) throw new Exception('Одна из карточек ПО отсутствует.');
			$this->stdout("#$source {$old->name} → #$target {$new->name}\n");
			if ($delete) {
				if ($sourceSignature !== $this->signature($old->attributes, $old->manufacturer->name ?? null)
					|| $targetSignature !== $this->signature($new->attributes, $new->manufacturer->name ?? null)) {
					throw new Exception('Определения ПО отличаются от выгрузки. Снимите новый каталог.');
				}
				foreach (self::LINKS as $type => [$table, $owner]) {
					if (array_key_exists($type, $plan)) {
						$this->checkTransferLinks($type, $source, $target, $plan[$type]);
						continue;
					}
					if ($this->catalogLinks($type)->andWhere([$owner=>$source])->exists()) {
						throw new Exception("У карточки #$source остались связи $type.");
					}
				}
				if ($old->scans_id) throw new Exception("У карточки #$source задан основной скан.");
			}
			$ids = $delete ? Soft::installationCandidates($source, $old->itemsArray, true)
				: $this->catalogLinks('passports')->select('comp_id')->distinct()->andWhere(['soft_id'=>$source])->orderBy('comp_id')->column();
			$found = [];
			$affected = 0;
			foreach ($ids as $id) {
				$comp = $move ? Comps::findBySql('SELECT * FROM comps WHERE id = :id FOR UPDATE', [':id'=>$id])->one()
					: Comps::findOne($id);
				if (!$comp) throw new Exception("ОС #$id отсутствует.");
				if ($move) {
					if ($comp->archived) continue;
					// Пока обрабатывались предыдущие ОС, оператор мог изменить этот паспорт.
					$passport = $db->createCommand('SELECT soft_id FROM soft_in_comps WHERE comp_id = :id FOR UPDATE',
						[':id'=>$id])->queryColumn();
					if (!in_array($source, $passport)) continue;
				}
				$affected++;
				if (isset($this->recognize($comp->raw_soft, $id)->items[$source])) {
					if (!isset($this->recognize($comp->raw_soft, $id, $source)->items[$target])) {
						throw new Exception("На ОС #$id обнаружен X, после удаления X продукт Y не распознаётся.");
					}
					$found[$id] = true;
				}
				if ($move) {
					// Сохраняем паспорт штатно, включая журнал и пересчёт производных связей.
					$comp->soft_ids = array_values(array_unique(array_merge(array_diff($passport, [$source]), [$target])));
					$comp->forceRescan = true;
					if (!$comp->save(false)) throw new Exception("Не удалось сохранить паспорт ОС #$id.");
					$links = (new Query())->from('soft_in_comps')->where(['comp_id'=>$id]);
					if ((clone $links)->andWhere(['soft_id'=>$source])->exists() || (int)$links->andWhere(['soft_id'=>$target])->count() !== 1) {
						throw new Exception("Не удалось подтвердить замену в паспорте ОС #$id.");
					}
				}
			}
			if ($move && $this->catalogLinks('passports')->andWhere(['soft_id'=>$source])->exists()) {
				throw new Exception("У ПО #$source появились новые паспортные привязки. Перенос пары отменён.");
			}
			if ($this->apply && $delete) {
				// При объединении связанных карточек сохраняем отдельное пояснение X в записной книжке Y.
				$comment = trim((string)$old->comment);
				if ($plan && $comment !== '' && $comment !== trim((string)$new->comment)
					&& !str_contains((string)$new->notepad, $comment)) {
					$new->notepad = (string)$new->notepad === '' ? $comment : $new->notepad."\n\n".$comment;
					if (!$new->save(false, ['notepad','updated_at','updated_by'])) {
						throw new Exception("Не удалось сохранить пояснение ПО #$source.");
					}
				}
				foreach ($plan as $type => $expected) {
					// Проверяем повторно после распознавания, непосредственно перед переносом.
					$this->checkTransferLinks($type, $source, $target, $expected);
					[$table, $owner, $related] = self::LINKS[$type];
					if ($type === 'lists') {
						$engine = $db->createCommand("SHOW TABLE STATUS WHERE Name = 'soft_in_lists'")->queryOne();
						if (in_array($engine['Engine'] ?? '', ['MyISAM','Aria'], true)) {
							$restoreLists = (new Query())->from($table)->where([$owner=>$source])->all();
						}
					}
					foreach (array_diff($expected['source'], $expected['target']) as $id) {
						$db->createCommand()->insert($table, [$owner=>$target, $related=>$id])->execute();
						if ($type === 'lists' && $restoreLists) {
							$addedListRows[] = ['id'=>$db->getLastInsertID(), $owner=>$target, $related=>$id];
						}
					}
					// До удаления X освобождаем проверенные внешние ключи; Y уже содержит каждую связь.
					$db->createCommand()->delete($table, [$owner=>$source, $related=>$expected['source']])->execute();
				}
				// После проверки блокирующих связей остались только задания архивных ОС.
				Soft::getDb()->createCommand()->delete('comps_rescan_queue', ['soft_id'=>$source])->execute();
				if ($old->delete() !== 1) throw new Exception("Не удалось удалить ПО #$source.");
				Soft::resetRecognitionCache();
				foreach ($plan as $type => $expected) {
					$this->checkTransferLinks($type, $source, $target, [
						'source'=>[], 'target'=>array_values(array_unique(array_merge($expected['source'], $expected['target']))),
					]);
				}
				foreach ($ids as $id) {
					$comp = Comps::findOne($id);
					$comp->forceRescan = true;
					if (!$comp->silentSave(false) || (isset($found[$id]) && empty($comp->swList->items[$target]['found']))) {
						throw new Exception("Не удалось подтвердить замену на ОС #$id.");
					}
				}
			}
			$this->stdout("Затронуто ОС: $affected, с обнаружением X: ".count($found).".\n");
		};
		try {
			$db->transaction($process, $isolation);
		} catch (\Throwable $error) {
			// Штатное удаление чистит junction. При откате возвращаем строки нетранзакционного списка.
			if ($restoreLists && Soft::find()->where(['id'=>$source])->exists()) {
				foreach ($restoreLists as $row) $db->createCommand()->upsert('soft_in_lists', $row, false)->execute();
				foreach ($addedListRows as $row) $db->createCommand()->delete('soft_in_lists', $row)->execute();
			}
			throw $error;
		}
		$this->stdout($this->apply ? "Изменения применены.\n" : "Предпросмотр. Для записи добавьте --apply=1.\n");
		return ExitCode::OK;
	}

	/** Сверяет обе стороны с выгрузкой и исключает создание новых рёбер в графе компонентов. */
	private function checkTransferLinks(string $type, int $source, int $target, array $expected): void
	{
		[$table, $owner, $related] = self::LINKS[$type];
		foreach (['source'=>$source, 'target'=>$target] as $side=>$id) {
			$wanted = $expected[$side] ?? null;
			if (!is_array($wanted) || !array_is_list($wanted)) throw new Exception("Нет списка $type/$side.");
			foreach ($wanted as $value) {
				if (!is_int($value) || $value < 1) throw new Exception("Недопустимый ID связи $type.");
			}
			sort($wanted, SORT_NUMERIC);
			$actual = (new Query())->select($related)->from($table)->where([$owner=>$id])->orderBy($related)->column();
			if (array_map('intval', $actual) !== $wanted) throw new Exception("Связи $type карточки #$id изменились.");
		}
		if ($type === 'components' && array_diff($expected['source'], $expected['target'])) {
			throw new Exception('У целевой карточки отсутствуют подтверждённые связи компонентов.');
		}
	}

	/**
	 * Пересохраняет все записи ПО через silentSave() с отключённым кешем и пересканированием.
	 *
	 * Перед запуском устанавливает Soft::$disable_cache = true и
	 * Soft::$disable_rescan = true для предотвращения побочных эффектов.
	 * Выводит имя каждой записи в stdout.
	 *
	 * Использование: yii soft/resave
	 *
	 * @return int ExitCode::OK
	 */
	public function actionResave()
	{
		Soft::$disable_cache=true;
		Soft::$disable_rescan=true;
		foreach (\app\models\Soft::find()->all() as $soft) {
			/** @var Soft $soft */
			echo "{$soft->name}\n";
			$soft->silentSave();
		}
		
		return ExitCode::OK;
	}
}
