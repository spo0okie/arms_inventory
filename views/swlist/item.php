<?php

use app\components\widgets\page\ModelWidget;
use app\models\SwList;
use yii\helpers\Html;
/**
 * Created by PhpStorm.
 * User: Spookie
 * Date: 17.02.2018
 * Time: 0:47
 *
 * @var $this yii\web\View
 * @var $model app\models\SwList
 * @var array $item
 */

if (!isset($classes)) $classes=[];

if (!isset($style))
	$style='';
else $style="style='$style'";


if ($item['saved']) {
    if ($item['found']){
        $classes[]='saved-found';
    } else {
        $classes[]='saved-missed';
    }
} else {
    $classes[]='unsaved-found';
}

if (isset($item['hit'])&&is_object($item['hit'])) {
    $hitlist=$this->render('/soft-hits/item',['items'=>$item['hit']->hit_items]);
} else $hitlist=null;

$product=\app\models\Soft::fetchItem($item['id']);
$dev=\app\models\Manufacturers::fetchItem($product->manufacturers_id);

// Ставим тег непосредственно после своей версии, сохраняя остальные версии продукта.
$renderVersions = static function (array $entry): string {
	if (empty($entry['versionTags'])) return Html::encode(SwList::versionSuffix($entry));
	$versions = [];
	foreach ($entry['packages'] ?? [] as $package) {
		$version = trim($package['version'] ?? '');
		if ($version !== '') $versions[$version] = Html::encode($version);
	}
	foreach ($entry['versionTags'] as $version=>$badges) {
		$versions[$version] = Html::tag('span', Html::encode($version).' '.implode(' ', $badges), ['class'=>'d-inline-block']);
	}
	return ' '.implode(' ', $versions);
};

?>

<tr class="software_item <?= implode(' ',$classes) ?>" <?= $style ?>>
    <td class="os-name"><?= $model->name ?></td>
    <td class="manufacturer">
        <?php /* noDelete: продукт/производитель в этом списке всегда имеет обратные ссылки
        (он привязан или обнаружен на этой же ОС), корзина тут невозможна - незачем и считать */ ?>
        <?= ModelWidget::widget(['model'=>$dev,'options'=>['noDelete'=>true]]) ?>
    </td>
    <td class="product">
		<?= ModelWidget::widget(['model'=>$product,'options'=>['hitlist'=>$hitlist,'noDelete'=>true]]).$renderVersions($item) ?>
		<?php if (!empty($item['components'])) { ?>
			<details <?= !empty($item['showComponents']) ? 'open' : '' ?>>
				<summary>Компоненты (<?= count($item['components']) ?>)</summary>
				<ul>
				<?php foreach ($item['components'] as $component) { ?>
					<li><?= ModelWidget::widget(['model'=>\app\models\Soft::fetchItem($component['id']), 'options'=>['noDelete'=>true]]).$renderVersions($component) ?></li>
				<?php } ?>
				</ul>
			</details>
		<?php } ?>
    </td>
    <td class="passport_tools">
        <?php
        if(!is_null($model->arm_id)) {
            if (!$item['saved']) {
	            if ($item['agreed']) echo \yii\helpers\Html::a(
                    '<i class="fas fa-plus-circle"></i>',
                    ['/comps/addsw', 'id' => $model->id, 'items' => $product->id],
                    ['title' => 'Вписать ПО в паспорт']
                );
            } else {
                echo \yii\helpers\Html::a(
                    '<i class="fas fa-minus-circle"></i>',
                    ['/comps/rmsw', 'id' => $model->id, 'items' => $product->id],
                    ['title' => 'Убрать из паспорта']
                );
            }
        }
        ?>
    </td>
</tr>


