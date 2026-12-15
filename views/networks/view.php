<?php

use app\components\ShowArchivedWidget;
use app\components\TabsWidget;
use app\components\widgets\page\CornerWidget;
use app\components\TextFieldWidget;
use yii\helpers\Url;
use yii\web\YiiAsset;

/* @var $this yii\web\View */
/* @var $model app\models\Networks */
/* @var $ips app\models\NetIps[] */
Url::remember();

$this->title = $model->sname;
//крошки собираются автоматически в layout (views/layouts/main.php)
YiiAsset::register($this);

$corner=CornerWidget::widget(['model'=>$model,'archivedOptions'=>['reload'=>true]]);
$showEmpty= Yii::$app->request->get('showEmpty',false);


$notepadRender='';
$notepadLines=0;
$notepad=strlen(trim($model->notepad??''));
if ($notepad) {
	$notepadRender=\app\components\ModelFieldWidget::renderFieldValue($model,'notepad');
	$notepadLines=count(explode("\n",trim($model->notepad)));
}
$notepadCompact=$notepadLines<=Yii::$app->params['networkInlineDescriptionLimit'];

$segmentRender='';
$segmentLines=0;
if (is_object($model->segment) && trim($model->segment->history??'')) {
	$segmentRender=\app\components\ModelFieldWidget::renderFieldValue($model->segment,'history');
	$segmentLines=count(explode("\n",trim($model->segment->history)));
}
$segmentCompact=$segmentLines<=Yii::$app->params['networkInlineDescriptionLimit'];

$showSegment=(
	Yii::$app->params['networkDescribeSegment']===true
	||
	Yii::$app->params['networkDescribeSegment']==='auto' && !$notepad
);


//формируем заголовок странички
$this->params['headerContent'] =
	'<div class="d-flex flex-row">'
		.'<div class="pe-5 flex-fill">'
			.$this->render('card',['model'=>$model])
			.(($notepad&&$notepadCompact)?$notepadRender:'');
	
			if (!$notepad&&$showSegment&&$segmentCompact) {
				$this->params['headerContent'] .= $segmentRender;
				$showSegment=false;
			}

			$this->params['headerContent']
			.= '</div>'
		.'<div class="pe-0 text-nowrap">'
			.$corner
			.$this->render('calc',['model'=>$model])
		.'</div>'
	.'</div>';

$tabs=[];

$tabs[]=[
	'id'=>'ip-table',
	'label'=>'Адреса',
	'content'=>$this->render('ip-table',['model'=>$model]),
];

$tabs[]=TabsWidget::asyncDynagridTab('incomingConnections','network-connections-list','Вх. соединения',
	['/networks/incoming-connections-list','id'=>$model->id,'showArchived'=>ShowArchivedWidget::isOn()]
);

if ($notepad&&!$notepadCompact) {
	$tabs[]=[
		'id'=>'net-description',
		'label'=>'Описание сети',
		'content'=>$notepadRender,
	];
}


if ($showSegment) {
	$tabs[]=[
		'id'=>'segment-description',
		'label'=>'Описание сегмента',
		'content'=>$segmentRender,
	];
}

$nonWikiTabs=count($tabs);							//запоминаем сколько было вкладок
TabsWidget::addWikiLinks($tabs,$model->links);	//добавляем из вики
$addedWikiTabs=count($tabs)-$nonWikiTabs;			//считаем сколько добавили

if (
	Yii::$app->params['networkDescribeSegment']===true							//если нужно добавлять из сегмента
	||
	Yii::$app->params['networkDescribeSegment']==='auto' && !$addedWikiTabs		//или это авто и мы ничего не добавили из сети
) {
	if (is_object($model->segment)) TabsWidget::addWikiLinks($tabs,$model->segment->links);
}

$this->params['navTabs']=$tabs;
$this->params['tabsParams']=[
	'cookieName'=>'networks-view-tab-'.$model->id,
];
/*echo Tabs::widget([
	'items'=>$tabs,
	'options'=>[
		'class'=>'nav-pills',
	]
]);*/

