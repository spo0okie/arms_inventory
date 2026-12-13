<?php

use app\models\Techs;
use yii\helpers\Html;

/** @var Techs $model */
/** @var Techs[] $techs Список для одиночного акта передаёт act-single.php. */

// В акте АРМ сохраняем порядок оборудования и не запрашиваем состав для одиночного акта.
$techs??=array_merge([$model],$model->armTechs,$model->installedTechs);
$rows=count($techs);
$date=Yii::$app->formatter->asDate(time());
$recipient=$model->user;
$sender=$model->itStaff;
$orgName=Html::encode($recipient?->org?->uname);

// Незаданные реквизиты остаются пустыми. Показываем те же предупреждения для обоих вариантов.
if (!$recipient) {
	Yii::$app->session->setFlash('error','Пользователь оборудования не заполнен. Кому передавать?');
} else {
	if (!$recipient->org) Yii::$app->session->setFlash('error','Организация пользователя не заполнена');
	if (!$recipient->orgStruct) Yii::$app->session->setFlash('error','Подразделение пользователя не заполнено');
}
if (!$sender) Yii::$app->session->setFlash('error','Сотрудник ИТ отдела не заполнен. Кто будет передавать?');
?>
<div class="arm_act">
	<div class="text-center">
		<?= $orgName ?>
		<hr>
	</div>
	<div class="row">
		<div class="col-10"></div>
		<div class="col-2">
			<table class="w-100 table table-bordered table-sm border-dark">
				<tr>
					<td class="w-50 text-center">
						Номер документа
					</td>
					<td class="w-50 text-center">
						Дата составления
					</td>
				</tr>
				<tr>
					<td></td>
					<td class="w-50 text-center">
						<?= $date ?>
					</td>
				</tr>
			</table>
		</div>
	</div>
    <div class="text-center my-2">
        <h1>AKT</h1>
		<strong>передачи во временное пользование учетных единиц, принадлежащих компании <?= $orgName ?></strong>
    </div>
	<table class="table table-bordered border-dark w-100 text-center my-5">
		<tr>
			<td rowspan="2">
				Номер
			</td>
			<td rowspan="2">
				Отдел
			</td>
			<td rowspan="2">
				Получатель (ФИО)
			</td>
			<td colspan="4">
				Объект основных средств и ТМЦ
			</td>
			<td colspan="2">
				Получено во временное пользование
			</td>
			<td rowspan="2">
				Комментарий (указание дефектов)
			</td>
		</tr>
		<tr>
			<td>
				Наименование ОС или ТМЦ
			</td>
			<td>
				Количество
			</td>
			<td>
				Инвентарный номер
			</td>
			<td>
				Серийный номер
			</td>
			<td>
				Подпись
			</td>
			<td>
				Дата
			</td>
		</tr>
		<?php foreach ($techs as $index=>$tech) { ?>
			<tr>
				<?php if ($index===0) { ?>
					<td rowspan="<?= $rows ?>">1</td>
					<td rowspan="<?= $rows ?>"><?= Html::encode($recipient?->orgStruct?->name) ?></td>
					<td rowspan="<?= $rows ?>"><?= Html::encode($recipient?->Ename) ?></td>
				<?php } ?>
				<td>
					<?= Html::encode($tech->model->type->name) ?>
					<?= Html::encode($tech->model->nameWithVendor) ?>
				</td>
				<td>1</td>
				<td><?= Html::encode($tech->num) ?></td>
				<td><?= Html::encode($tech->sn) ?></td>
				<td></td>
				<td><?= $date ?></td>
				<td></td>
			</tr>
		<?php } ?>
	</table>

	<table class="table table-borderless text-center  w-50">
		<?php foreach (['Передал'=>$sender,'Принял'=>$recipient] as $role=>$person) { ?>
			<tr>
				<td class="py-4"><?= $role ?></td>
				<td class="py-4"><?= Html::encode($person?->Doljnost) ?></td>
				<td class="py-4">_________________</td>
				<td class="py-4"><?= Html::encode($person?->Ename) ?></td>
				<td class="py-4"><?= $date ?></td>
			</tr>
		<?php } ?>
	</table>
</div>
