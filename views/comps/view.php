<?php

/** @var yii\web\View $this */
/** @var app\models\Comps $model */

use app\components\ModelFieldWidget;
use app\components\ShowArchivedWidget;
use app\helpers\FieldsHelper;
use app\models\Comps;
use app\models\HwListItem;
use app\models\Manufacturers;
use app\models\SoftTagDecision;
use app\models\SoftVersionTagRule;
use yii\helpers\Html;
use yii\helpers\Url;
use app\components\widgets\page\CornerWidget;
use app\components\widgets\page\ModelWidget;

$domain = is_object($model->domain)?$model->domain->name:'- не в домене - ';

$this->title = 'ОС '.$domain.'\\'.strtolower($model->name);
//крошки собираются автоматически в layout (views/layouts/main.php)
Url::remember();
$manufacturers= Manufacturers::fetchNames();
$model->swList->sortByName();

$skipMonitors=is_object($model->arm)?($model->arm->monitorsCount):false;
// Задаём режим архивных элементов до рендера карточек и списков.
$cornerWidget=CornerWidget::widget(['model'=>$model]);

// Загружаем решения сразу для всех отмеченных версий ОС.
$matches = SoftVersionTagRule::forComputer($model);
$decisions = $matches ? SoftTagDecision::forInstallations(['comp_id'=>$model->id,'soft_id'=>array_keys($matches)]) : [];
$versionTags = [];
foreach ($matches as $softId=>$versions) {
	foreach ($versions as $version=>$tags) {
		foreach ($tags as $tag) {
			$badge = $tag->renderItem($this);
			if ($tag->status_set) {
				$badge .= ' '.$this->render('/tags/_decision', [
					'tagId'=>$tag->id, 'compId'=>$model->id, 'softId'=>$softId,
					'version'=>$version, 'from'=>'comps',
					'decision'=>$decisions[$tag->id][$model->id][$softId][$version] ?? null,
				]);
			}
			$versionTags[$softId][$version][] = $badge;
		}
	}
}

$expanded = ['free'=>false, 'ignored'=>false];
$soft=[
	'free'=>[],
	'ignored'=>[],
	'agreed'=>[],
	'other'=>[]
];
foreach ($model->swList->getSoftEffective() as $item) {
	// Тег вложенного компонента раскрывает и список компонентов, и категорию ПО.
	$item['versionTags'] = $versionTags[$item['id']] ?? [];
	foreach ($item['components'] ?? [] as $index=>$component) {
		$item['components'][$index]['versionTags'] = $versionTags[$component['id']] ?? [];
	}
	$item['showComponents'] = (bool)array_filter(array_column($item['components'] ?? [], 'versionTags'));
	$category = match (true) {
		(bool)$item['ignored']=>'ignored',
		(bool)$item['free']=>'free',
		(bool)$item['agreed']=>'agreed',
		default=>'other',
	};
	if ($item['versionTags'] || $item['showComponents']) $expanded[$category] = true;
	$soft[$category][] = $item;
}

	$absorbTitle='Связать (поглотить) клона с этой ОС: недостающие свойства, привязки '
		.'(связанные объекты) и журнал входов клона перейдут к этой ОС. Сам клон будет удалён';

	//qtip-подсказки категорий согласования софта (см. docs/help/models/comps/raw_soft.md
	//и docs/help/guides/arm-passport.md)
	$softHints=[
		'ignored'=>'Продукты из служебного списка ПО «Игнорируемое» (справочник «Списки ПО»): '
			.'системные компоненты, драйверы и прочий шум. Лицензионный учёт не нужен.<br>'
			.'Список с тегами открыт по умолчанию. Нажмите заголовок, чтобы свернуть или раскрыть его.',
		'free'=>'Продукты из служебного списка ПО «Бесплатное»: лицензионный учёт не нужен.<br>'
			.'Список с тегами открыт по умолчанию. Нажмите заголовок, чтобы свернуть или раскрыть его.',
		'agreed'=>'Продукты из реестра согласованного ПО — разрешённые к использованию.',
		'other'=>'Распознанные продукты, не входящие ни в один из служебных списков ПО. '
			.'Это рабочая очередь: софт нужно либо согласовать (внести в реестр согласованного ПО), '
			.'либо запретить/удалить с машины.',
		'unrecognized'=>'Строки отпечатка софта, которые не удалось сопоставить ни с одним '
			.'программным продуктом. Кнопка «Создать продукт из этого элемента» заводит новый '
			.'продукт прямо из строки; после появления продукта строка при следующем рескане '
			.'попадёт в одну из категорий выше.',
	];
?>

<div class="comps-view row">
	<div class="col-md-6">
		<?= $this->render('card',['model'=>$model,'ips_glue'=>'<br/>']) ?>
		<?= \app\components\integrations\PanelsWidget::widget(['model'=>$model]) ?>

		<?php /* data-doc-anchor: цели подсветки из документации (docs/help/models/comps.md) */ ?>
		<div class="hardware_settings" data-doc-anchor="hardware">
			<?= ModelFieldWidget::renderCompositeTitle($model,['raw_hw','exclude_hw'],'Железо') ?>
			<table><?php
				foreach ($model->getHardArray() as $item) if (!$item->globIgnored()){
					$classes=[];
					$style='';
					if ($item->type== HwListItem::$TYPE_MONITOR && $skipMonitors) {
						$classes[]='archived-item';
						$style="style='".ShowArchivedWidget::archivedDisplay(true,ShowArchivedWidget::isOn())."'";
					}
					echo $this->render('/hwlist/item',
						compact('model','item', 'manufacturers','classes','style')
					);
				} ?>
			</table>
		</div>
		<div class="dupes" data-doc-anchor="dupes">
			<?php if (count($model->dupes)) { ?>
				<?= Html::tag('h3','Подозрение на дубликаты в БД',FieldsHelper::toolTipOptions(
					'Подозрение на дубликаты в БД',
					'Записи ОС с таким же именем хоста в этом же окружении/песочнице — '
						.'вероятно, клоны одной и той же машины. '
						.'Архивные записи не учитываются.'
				)) ?>
				<?php foreach ($model->dupes as $comp) { ?>
 					<?= ModelWidget::widget(['model'=>$comp]) ?>
					<?= Html::a('<span class="fas fa-link"></span>',
						['/comps/absorb','id'=>$model->id,'absorb_id'=>$comp->id],
						FieldsHelper::toolTipOptions('Поглотить клона',$absorbTitle)
					) ?>
					<br />
				<?php } ?>
			<?php } ?>
		</div>

	</div>
	<div class="col-md-6">
		<?= $cornerWidget ?>
		<div class="software_settings" data-doc-anchor="software">
			<?= ModelFieldWidget::renderCompositeTitle($model,['raw_soft','soft_ids'],'Софт','h3') ?>
			<?php
			echo ModelFieldWidget::widget([
				'model'=>$model,
				'field'=>'softRescans',
				'card_options'=>['cardClass'=>'alert-striped mb-3'],
			]);
			?>
			<table>
			<?php foreach (['ignored'=>'Игнорируемый', 'free'=>'Бесплатный'] as $category=>$label): ?>
				<?php
				// Начальное состояние общее для всех строк. Вручную можно свернуть и список с тегами.
				$style = $expanded[$category] ? '' : 'display:none';
				$toggle = "jQuery(this).closest('table').find('tr.$category, .{$category}_hint, .{$category}_arrow').toggle()";
				?>
				<tr id="<?= $category ?>_toggle">
					<td colspan="4">
						<?= Html::tag('h4',
							'<span class="text-muted '.$category.'_arrow" style="'.$style.'">&#9662;</span>'
							.'<span class="text-muted '.$category.'_arrow" style="'.($expanded[$category] ? 'display:none' : '').'">&#9656;</span> '.$label,
							['class'=>'href','onclick'=>$toggle] + FieldsHelper::toolTipOptions($label.' софт', $softHints[$category])
						) ?>
						<?php if ($soft[$category]): ?>
							<span class="<?= $category ?>_hint" style="<?= $expanded[$category] ? 'display:none' : '' ?>"><?= count($soft[$category]) ?> элементов скрыто</span>
						<?php endif ?>
					</td>
				</tr>
				<?php foreach ($soft[$category] as $item) {
					echo $this->render('/swlist/item', compact('item','model','style') + ['classes'=>[$category]]);
				} ?>
			<?php endforeach ?>
			<tr><td><?= Html::tag('h4','Согласованный',
				FieldsHelper::toolTipOptions('Согласованный софт',$softHints['agreed'])) ?></td></tr>
				<?php foreach ($soft['agreed'] as $item) echo $this->render('/swlist/item', compact('item', 'model')); ?>
			<tr><td><?= Html::tag('h4','Требующий согласования',
				FieldsHelper::toolTipOptions('Софт, требующий согласования',$softHints['other'])) ?></td></tr>
				<?php foreach ($soft['other'] as $item)	echo $this->render('/swlist/item', compact('item', 'model')); ?>
			<tr><td><?= Html::tag('h4','Не распознанный',
				FieldsHelper::toolTipOptions('Не распознанный софт',$softHints['unrecognized'])) ?></td></tr>
				<?php if (is_array($model->swList->data)) foreach ($model->swList->data as $item) { ?>
					<?= $this->render('/swlist/item_unrecognized', compact('model','item')) ?>
				<?php } ?>
			</table>
		</div>

	</div>
</div>
