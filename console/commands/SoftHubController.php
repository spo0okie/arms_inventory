<?php

namespace app\console\commands;

use app\components\softHub\{Acceptance, Catalog, Identity, Onboarding, Planner, Publication, Pull, Snapshot};
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;

/** Ручная подготовка и проверка каталога ПО. Не включает регулярный обмен. */
final class SoftHubController extends Controller
{
	/** Создаёт идентичность. Только роль hub присваивает UUID всему эталону. */
	public function actionInit(string $role, ?string $hub = null): int
	{
		$row = Identity::initialize(Yii::$app->db, $role, $hub);
		$this->stdout("UUID инсталляции {$row['uuid']}\n");
		return ExitCode::OK;
	}

	/** Сохраняет неизменяемую ревизию эталона в новый файл. */
	public function actionSnapshot(string $file): int
	{
		$doc = Catalog::read(Yii::$app->db, static fn($db)=>Snapshot::build(Catalog::load($db)));
		Catalog::save($file, $doc);
		$this->stdout("Ревизия {$doc['manifest']['revision']}\n");
		return ExitCode::OK;
	}

	/** Создаёт локальный отчёт без записи в БД. Неразобранные строки дают ненулевой код. */
	public function actionPlan(string $snapshot, string $plan, ?string $decisions = null): int
	{
		$doc = Catalog::open($snapshot);
		$choices = $decisions === null ? [] : Catalog::open($decisions);
		$report = Catalog::read(Yii::$app->db, static fn($db)=>(new Planner())->build($db, $doc, $choices));
		Catalog::save($plan, $report);
		$this->stdout("plan_hash=".Catalog::hash($report)."\n");
		$this->stdout('ПО: '.count($report['actions']['soft']).', производителей: '.count($report['actions']['manufacturers'])
			.', конфликтов: '.count($report['issues']).".\n");
		return $report['issues'] ? ExitCode::DATAERR : ExitCode::OK;
	}

	/** Применяет сверенный план в окно обслуживания. После этого требуется рескан и приёмка. */
	public function actionApply(string $plan, string $backup, string $approval): int
	{
		$hash = Onboarding::apply(Yii::$app->db, Catalog::open($plan), $backup, Catalog::open($approval));
		$this->stdout("План $hash записан. Проверьте очередь comps/rescan и выполните soft-hub/accept.\n");
		return ExitCode::OK;
	}

	/** Подтверждает наборы обнаружений, паспортов и связей после пересканирования. */
	public function actionAccept(string $planHash): int
	{
		$this->stdout("Принята ревизия ".Acceptance::accept(Yii::$app->db, $planHash)."\n");
		return ExitCode::OK;
	}

	/** Выпускает утверждённые определения на хабе. */
	public function actionPublish(?string $file = null): int
	{
		$release = Publication::publish(Yii::$app->db);
		if ($file !== null) Catalog::save($file,$release);
		$this->stdout("Выпуск №{$release['number']}, ревизия {$release['snapshot']['manifest']['revision']}\n");
		return ExitCode::OK;
	}

	/** Загружает один завершённый выпуск. */
	public function actionPull(?string $file = null): int
	{
		$this->stdout(Pull::sync(Yii::$app->db,$file === null ? null : static fn()=>Catalog::open($file))."\n");
		return ExitCode::OK;
	}

	/** Проверяет рескан после pull без повторного импорта. */
	public function actionVerify(): int
	{
		$this->stdout('Проверено выпусков: '.Pull::verify(Yii::$app->db)."\n");
		return ExitCode::OK;
	}

	/** История выпусков, позиция слияний, незавершённые проверки и ошибки. */
	public function actionStatus(): int
	{
		$data = [
			'installation'=>Identity::installation(Yii::$app->db),
			'pull'=>(Yii::$app->params['soft.hub.pull'] ?? false) === true,
			'imports'=>(new Query())->select(['plan_hash','revision','created_at','accepted_at'])->from('soft_hub_imports')->all(),
			'releases'=>(new Query())->select(['number','merge_seq','revision','created_at','verified_at','changes'])
				->from('soft_hub_releases')->orderBy('number DESC')->limit(5)->all(),
			'errors'=>(new Query())->from('soft_hub_errors')->orderBy('id DESC')->limit(10)->all(),
		];
		$this->stdout(json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n");
		return ExitCode::OK;
	}
}
