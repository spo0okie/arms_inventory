<?php

use app\components\DynaGridWidget;
use app\models\MaintenanceJobs;
use yii\helpers\Html;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ArrayDataProvider */
/* @var $model MaintenanceJobs */

// Добавляем JS-код в страницу
$this->registerJs(<<<JS
    function adjustTreePrefixHeights() {
        $('.tree_col').each(function () {
            var \$cell = \$(this);
            var cellHeight = \$cell.height();
            var \$prefix = \$cell.closest('tr').find('.table-tree-prefix');
            if (\$prefix.length) {
                \$prefix.height(cellHeight);
            }
        });
    }

    $(document).ajaxComplete(function () {
        if (\$('.tree_col').length > 0) {
            adjustTreePrefixHeights();
        }
    });

    $(document).on('pjax:end', function () {
        adjustTreePrefixHeights();
    });

    $(window).on('resize', function () {
        adjustTreePrefixHeights();
    });

    if (window.ResizeObserver) {
        const resizeObserver = new ResizeObserver(() => {
            adjustTreePrefixHeights();
        });

        $(document).on('tableUpdated', function () {
            \$('.tree_col').each(function () {
                resizeObserver.observe(this);
            });
        });
    }
JS
);

?>

<div class="children-tree">

	<?= DynaGridWidget::widget([
		'id' => 'maintenance-jobs-index',
		// Настройки вкладки принимает карточка, а это действие возвращает только дерево.
		'pageUrl'=>['/maintenance-jobs/view','id'=>$model->id],
		'header' => Html::encode($this->title),
		'columns' => require 'columns.php',
		'createButton' => null,
		'dataProvider' => $dataProvider,
		'panel' => false,
		'toggleButtonGrid'=>[
			'label' => '<i class="fas fa-wrench fa-fw"></i>',
			'title' => 'Персонализировать настройки таблицы',
			'data-pjax' => false,
			'class' => 'd-none',
		],
		'gridOptions' => [
			'layout'=>'{dynagrid}{items}',
			'showFooter' => false,
			'pjax' => true,
			'pjaxSettings' => [
				'options'=>[
					'timeout'=>30000,
					'enablePushState'=>false,
					'enableReplaceState'=>false,
					//'linkSelector'=>'tr#service-connections-list-filters td input,thead.service-connections-list tr th a',
					//'linkSelector'=>'thead.service-connections-list tr th a'
					//'formSelector'=>'#service-connections-list-pjax form',
				]
			],
		],
	]) ?>
</div>

