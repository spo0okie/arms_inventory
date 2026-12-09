<?php
/**
 * Created by PhpStorm.
 * User: spookie
 * Date: 16.11.2018
 * Time: 9:05
 */

namespace app\components;

use app\assets\DokuWikiAsset;
use app\helpers\StringHelper;
use app\helpers\WikiHelper;
use app\models\base\ArmsModel;
use app\models\ui\WikiCache;
use Yii;
use yii\base\Widget;

class WikiTextWidget extends Widget
{
	// Заглушка для ожидания загрузки данных
	const PLACEHOLDER='<div class="spinner-border" role="status">'
		.'<span class="visually-hidden">Loading...</span>'
		.'</div>';
	
	/** @var \app\models\base\ArmsModel */
	public $model;
	public $field;
	public $outerClass='';
	
	public function run()
	{
		DokuWikiAsset::register($this->view);
		$class=get_class($this->model);
		$id=StringHelper::class2Id($class)
			.'-'.$this->model->id
			.'-'.StringHelper::class2Id($this->field);
		
		$field=StringHelper::removeSuffix($this->field);
		$cache=WikiCache::fetchCache( //при кэшировании всегда ссылаемся на оригинальный атрибут без суффикса Recursive
			WikiCache::internalPath($class, $this->model->id,$field)
		);
		
		//данные - либо из кэша, либо отображаем предварительно сырые
		// Старые файлы кэша содержат адреса прокси DokuWiki в метаданных схем.
		$data=WikiHelper::normalizeInventoryTooltips($cache->data);
		$rawData=$this->model->{$this->field};
		$emptyData=trim($rawData)=='';
		if (!$data) $data=$rawData;
		//кладем данные в контент блок
		$content='<div id="'.$id.'" class="dokuwiki '.$this->outerClass.'">'.$data.'</div>';
		
		$outdated=false;
		if ($this->model->hasAttribute('updated_at')) {
			$outdated=$this->model->updated_at>$cache->updated_at;
		}
		
		//если данные требуют обновления - добавляем скрипт обновления контент-блока
		if (!$emptyData && ($outdated || !$cache->valid)) $content.='<script>
			$.get(
				armsUrlBase+"/wiki/render-field?class='.urlencode($class).'&id='.$this->model->id.'&field='.$this->field.'",
				function(data) {
					$("#'.$id.'").html(data);
					'.(DokuWikiAsset::$dokuWikiInit).'
				}
            )
		</script>';
		
		return $content;
			
	}
}