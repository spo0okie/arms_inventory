<?php
/**
 * Превью скана
 */

use app\models\Scans;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $model app\models\Scans */
	$model_id=$model->id;

if (!isset($tile_class)) $tile_class='scans-thumb-tile';
if (!isset($img_class)) $img_class='scans-thumb-img';

if (!isset($static_view)) $static_view=false;
?>
<div class="<?= $tile_class ?>" id="scan_thumb_tile_<?= $model_id ?>">
    <div class="<?= $img_class ?>">

        <?php if (!$model->fileExists) {
            echo Html::img(Scans::noThumb(),['title'=>"Ошибка: файл ".$model->shortFname." не обнаружен!"]);
        } else {
	        // PDF открывается в браузере, изображения — в диалоге на этой странице.
			$isImage=strtolower($model->format ?? '')!=='pdf';
			$img=$model->idxThumb;
			echo match ($img) {
				Scans::$NO_ORIG_ERR => Html::img(Scans::noThumb(), ['title' => "Ошибка: файл " . $model->shortFname . " не обнаружен!"]),
				// Если генератор миниатюр не справился, оставляем доступ к оригиналу.
				Scans::$RENDERING_ERR => Html::a(
					Html::img(Scans::noThumb(), ['title'=>"Открыть файл ".$model->shortFname,'alt'=>$model->shortFname]),
					$model->url,
					['data-pjax'=>'0']
				),
				default => Html::a(
					Html::img($img,['alt'=>$model->noidxFname,'title'=>$model->noidxFname]),
					$model->url,
					['class'=>$isImage?'scan-image':null,'data-pjax'=>'0']
				),
			};
        }

        if (!$static_view) { ?>
            <div class="scans-thumb-ctrls">
                <span class="fas fa-trash"  title="Удалить" onclick="scansDeleteConfirm(<?= $model_id ?>)"></span>
            </div>
        <?php } ?>
    </div>

</div>
