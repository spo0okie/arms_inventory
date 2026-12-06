<?php

/* @var $this View */
/* @var $content string */

use spo0okie\yii2ModalAjax\ModalAjax;
use app\components\Alert;
use app\components\TabsWidget;
use app\models\Users;
use yii\bootstrap5\Breadcrumbs;
use app\assets\AppAsset;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\JsExpression;
use yii\web\View;


AppAsset::register($this);
$this->registerLinkTag(['rel' => 'icon', 'type' => 'image/png', 'href' => Url::to(['/favicon.png'])]);

if (isset($this->params['layout-container'])) {
	$containerClass=$this->params['layout-container'];
} else {
	$containerClass='container container-large';
}

$request=Yii::$app->urlManager->parseRequest(Yii::$app->request);
$path=is_array($request)?$request[0]:'';

//Справка по странице — единый тогглер (иконка «?») в правом крае breadcrumbs,
//одинаково на списках и карточках. Иконка и панель развязаны (клик ловится
//делегированно по data-panel-target, см. docsPanel/panel.php), поэтому панель
//рендерится там, где ей место: на карточке — блоком под breadcrumbs (ниже),
//на списке — над таблицей (DynaGridWidget). Класс берём у контроллера.
$docsPanelBlock='';
$pageHelpIcon='';
$ctrl=Yii::$app->controller;
if ($ctrl && isset($ctrl->modelClass) && is_subclass_of($ctrl->modelClass,\app\models\base\ArmsModel::class)) {
	$pageHelpIcon=\app\components\HintIconWidget::widget([
		'model'=>$ctrl->modelClass,
		'action'=>$ctrl->action->id ?? 'index',
		'hintText'=>'Справка по этой странице',
	]);

	//инфопанель секции на карточке/формах (plans/help-inline.md): только тело,
	//тогглер — иконка в breadcrumbs выше; пустая секция не рендерит ничего.
	//view -> «Просмотр», update -> «Редактирование», create -> «Добавление» —
	//так все канонические секции модельной MD доносятся до своих страниц
	$actionSections=['view'=>'Просмотр','update'=>'Редактирование','create'=>'Добавление'];
	if ($section=$actionSections[$ctrl->action->id??null]??null) {
		$docsPanel=\app\components\DocsPanelWidget::widget([
			'model'=>$ctrl->modelClass,
			'sections'=>[$section],
		]);
		if ($docsPanel!=='') {
			$docsPanelBlock=Html::tag('div',$docsPanel,['class'=>'px-5 mb-2']);
		}
	}
}

//Авто-крошки: если вьюха не задала $this->params['breadcrumbs'] явно, собираем
//стандартный трейл из модели контроллера + действия + заголовка страницы
//($this->title вьюха ставит ДО рендера layout). Так крошки есть на ВСЕХ
//модельных страницах без дублирования кода по вьюхам; более полный/кастомный
//трейл по-прежнему задаётся явно во вьюхе и перекрывает авто-вывод (напр.
//update-страница добавляет средним звеном ссылку на карточку объекта).
if (empty($this->params['breadcrumbs'])
	&& $ctrl && isset($ctrl->modelClass)
	&& is_subclass_of($ctrl->modelClass,\app\models\base\ArmsModel::class)
) {
	$mc=$ctrl->modelClass;
	//$titles всегда объявлен (базовый ArmsModel) и осмыслен — этого требует
	//сторож tests/unit/models/ModelTitlesTest у всех модельных контроллеров
	$indexTitle=$mc::$titles;
	$autoCrumbs=[];
	//на не-index действиях первым пунктом — ссылка на список
	if (($ctrl->action->id??null)!=='index')
		$autoCrumbs[]=['label'=>$indexTitle,'url'=>['index']];
	//текущая страница — её заголовок (для index это уже плюрал), иначе плюрал
	$autoCrumbs[]=($this->title!==null && $this->title!=='')?$this->title:$indexTitle;
	$this->params['breadcrumbs']=$autoCrumbs;
}

//breadcrumbs с иконкой справки в правом крае (иконка — только если у страницы
//есть docs-модель); используется во всех трёх ветках шапки ниже.
//Иконку кладём ВНУТРЬ ленты (<li>, прижатый вправо через margin-left:auto,
//см. page-header.css), чтобы полоса осталась во всю ширину и симметричной —
//обёртка-флекс ужимала <ol> и ломала бордюрную полосу nav-header.
$crumbsBar=Breadcrumbs::widget([
	'links' => isset($this->params['breadcrumbs']) ? $this->params['breadcrumbs'] : [],
]);
if ($pageHelpIcon!=='') {
	$iconLi=Html::tag('li',$pageHelpIcon,['class'=>'docs-help-crumb']);
	$crumbsBar=str_contains($crumbsBar,'</ol>')
		//есть лента крошек — иконку добавляем последним пунктом
		? str_replace('</ol>',$iconLi.'</ol>',$crumbsBar)
		//крошек нет (Breadcrumbs вернул пусто) — строим минимальную ленту с
		//«Главная» (ровно как Yii авто-добавляет на прочих страницах) + иконка,
		//чтобы полоса была цельной, а иконка не висела голым <li> с маркером
		: Html::tag('ol',
			Html::tag('li',Html::a(Yii::t('yii','Home'),Yii::$app->homeUrl),['class'=>'breadcrumb-item'])
			.$iconLi,
			['class'=>'breadcrumb']
		);
}

$this->beginPage() ?>

<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>">
<head>
	<?= $this->render('theme-init') /* тема до CSS — иначе мигнёт светлым */ ?>
	<meta charset="<?= Yii::$app->charset ?>">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?= Html::csrfMetaTags() ?>
	<title><?= Html::encode($this->title) ?></title>
	<?php $this->head() ?>
</head>
<body>

<?php $this->beginBody() ?>

<?php /* Единый тогглер справки страницы. Намеренно отдельным <script> на vanilla JS:
   отдельный тег исполняется независимо (ошибка в чужом скрипте его не отменит),
   делегирование на document не требует DOM-ready и jQuery.ready-очереди, а jQuery
   нужен лишь для анимации панели (к моменту клика уже загружен). Клик по любой иконке
   справки (a[data-panel-target]) переключает подсветку атрибутов (body.help-mode);
   панель показывается/прячется, только если она есть на странице (на формах её нет). */ ?>
<script>
(function(){
	function key(){return 'helpMode:'+location.pathname;}
	document.addEventListener('click',function(e){
		var a=e.target.closest&&e.target.closest('a[data-panel-target]');
		if(!a) return;
		e.preventDefault();
		var on=!document.body.classList.contains('help-mode');
		document.body.classList.toggle('help-mode',on);
		try{localStorage.setItem(key(),on?'on':'off');}catch(_){}
		var sel=a.getAttribute('data-panel-target'), p=sel&&document.querySelector(sel);
		if(p){ if(window.jQuery){window.jQuery(p).slideToggle(150);} else {p.style.display=on?'':'none';} }
	});
	document.addEventListener('DOMContentLoaded',function(){
		try{
			if(localStorage.getItem(key())!=='on') return;
			document.body.classList.add('help-mode');
			var a=document.querySelector('a[data-panel-target]'),
				sel=a&&a.getAttribute('data-panel-target'),
				p=sel&&document.querySelector(sel);
			if(p) p.style.display='';
		}catch(_){}
	});
})();
</script>

<?php /* Подсветка элемента интерфейса по клику на ссылку из встроенной документации.
   Автор дока связывает строку описания с элементом двумя способами:
   - по ключу: в MD — обычной ссылкой [текст](#doc-anchor:КЛЮЧ) (её href переживает
     рендер, DocsHelper::rewriteHtmlLinks не трогает якоря) или raw-HTML
     <a data-doc-anchor="КЛЮЧ">; на самом элементе — атрибут data-doc-anchor="КЛЮЧ";
   - селектором: [текст](<#doc-select:СЕЛЕКТОР>) — без меток на элементах, цели ищутся
     CSS/jQuery-селектором (все совпадения). Для стабильных библиотечных элементов
     (заголовки сортировки, строка фильтров GridView), которые размечать руками
     расточительно. Правила выбора селекторов — docs/help/README.md.
   Клик по ссылке скроллит к цели и подсвечивает её на пару секунд
   (.doc-anchor-highlight, site.css). Если целей на странице нет — ссылка ведёт себя
   как обычная. Отдельный vanilla-<script> по тем же причинам, что и тогглер справки
   выше (независимое исполнение, делегирование без DOM-ready). */ ?>
<script>
(function(){
	var ANCHOR='#doc-anchor:', SELECT='#doc-select:';
	function inDocs(el){ return !!(el.closest && el.closest('.docs-panel,.docs-page,.modal')); }
	//все цели ссылки: по ключу data-doc-anchor либо по селектору (#doc-select:)
	function targetsOf(a){
		var href=a.getAttribute('href')||'';
		if(a.hasAttribute('data-doc-anchor') || href.indexOf(ANCHOR)===0){
			var k=a.hasAttribute('data-doc-anchor')
				? a.getAttribute('data-doc-anchor')
				: decodeURIComponent(href.slice(ANCHOR.length));
			if(!k) return [];
			var esc=(window.CSS&&CSS.escape)?CSS.escape(k):k.replace(/["\\]/g,'\\$&');
			return document.querySelectorAll('[data-doc-anchor="'+esc+'"]');
		}
		if(href.indexOf(SELECT)===0){
			var sel=decodeURIComponent(href.slice(SELECT.length));
			try{
				//jQuery даёт расширенные селекторы, но ТОЛЬКО формой .find():
				//$(строка) трактует '<' как HTML и создаёт элементы (инъекция)
				return window.jQuery
					? window.jQuery(document).find(sel).toArray()
					: document.querySelectorAll(sel);
			}catch(_){ return []; } //невалидный селектор - целей нет
		}
		return [];
	}
	document.addEventListener('click',function(e){
		var a=e.target.closest && e.target.closest(
			'a[href^="'+ANCHOR+'"], a[href^="'+SELECT+'"], a[data-doc-anchor]');
		if(!a) return;
		var list=targetsOf(a), targets=[];
		//цели — элементы вне документации и не сама ссылка
		for(var i=0;i<list.length;i++){ if(list[i]!==a && !inDocs(list[i])) targets.push(list[i]); }
		if(!targets.length) return;
		e.preventDefault();
		if(targets[0].scrollIntoView) targets[0].scrollIntoView({behavior:'smooth',block:'center'});
		targets.forEach(function(t){
			t.classList.remove('doc-anchor-highlight');
			void t.offsetWidth; //рестарт CSS-анимации при повторном клике
			t.classList.add('doc-anchor-highlight');
		});
		window.setTimeout(function(){
			targets.forEach(function(t){ t.classList.remove('doc-anchor-highlight'); });
		},2200);
	});
})();
</script>

<?php /* Обратное направление той же подсветки: ссылка привела не НА элемент интерфейса,
   а В документацию — на секцию страницы (якорь заголовка, DocsHelper::headingId) или
   на строку справочника атрибутов (#attr-<имя>, views/docs/model.php). Подсвечиваем
   цель тем же .doc-anchor-highlight, чтобы читатель видел, куда его привели: на длинной
   странице заголовок сам по себе теряется. Работает и при заходе по ссылке с якорем
   (DOMContentLoaded), и при переходе внутри страницы (hashchange + клик по ссылке
   с тем же якорем, на который hashchange уже не приходит).
   Внутристраничные переходы едут плавно сами (custom.css: scroll-behavior на :root),
   а при заходе С ДРУГОЙ страницы браузер открывает документ сразу на якоре — без
   движения непонятно, куда попал. Поэтому загрузку с якорем документации начинаем
   с верха страницы (мгновенно, до отрисовки анимаций) и плавно едем к цели —
   видно, что цель ниже начала документа. */ ?>
<script>
(function(){
	var DOCS='.docs-page,.docs-panel,.docs-attributes', TIMER=null;
	function targetOf(hash){
		//#doc-anchor:/#doc-select: - не якоря документа, их разбирает скрипт выше
		if(!hash || hash.length<2 || hash.indexOf('#doc-anchor:')===0 || hash.indexOf('#doc-select:')===0) return null;
		var target;
		try{ target=document.getElementById(decodeURIComponent(hash.slice(1))); }catch(_){ return null; }
		//подсвечиваем только цели внутри документации: якоря вкладок и прочих
		//виджетов приложения к этому механизму отношения не имеют
		return (target && target.closest && target.closest(DOCS)) ? target : null;
	}
	function highlight(target){
		if(target.scrollIntoView) target.scrollIntoView({behavior:'smooth',block:'center'});
		target.classList.remove('doc-anchor-highlight');
		void target.offsetWidth; //рестарт CSS-анимации при повторном переходе
		target.classList.add('doc-anchor-highlight');
		window.clearTimeout(TIMER);
		TIMER=window.setTimeout(function(){ target.classList.remove('doc-anchor-highlight'); },2200);
	}
	document.addEventListener('DOMContentLoaded',function(){
		var target=targetOf(window.location.hash);
		if(!target) return;
		//мгновенно в начало (не 'auto': оно взяло бы smooth из CSS и поехало вверх)
		try{ window.scrollTo({top:0,behavior:'instant'}); }catch(_){ window.scrollTo(0,0); }
		highlight(target);
		//страховка: если плавный скролл не отработал (свернутое окно, экзотика) -
		//доехать мгновенно, чтобы читатель не остался на верху страницы без цели
		window.setTimeout(function(){
			var r=target.getBoundingClientRect();
			if(r.bottom<0 || r.top>window.innerHeight)
				try{ target.scrollIntoView({behavior:'instant',block:'center'}); }
				catch(_){ target.scrollIntoView(); }
		},1000);
	});
	window.addEventListener('hashchange',function(){
		var target=targetOf(window.location.hash);
		if(target) highlight(target);
	});
	document.addEventListener('click',function(e){
		var a=e.target.closest && e.target.closest('a[href^="#"]');
		if(!a || !(a.closest && a.closest(DOCS))) return;
		var target=targetOf(a.getAttribute('href'));
		if(target) highlight(target);
	});
})();
</script>

<div class="wrap">

	<?= $this->render('menu') ?>
	<?php if (isset($this->params['navTabs'])) { ?>
		<div class="nav-header">
			<?= $crumbsBar ?>
			<?= Alert::widget() ?>
			<?= $docsPanelBlock ?>
			<?= $this->params['headerWidgets']??'' ?>
			<div class="px-5"><?= $this->params['headerContent'] ?></div>
		</div>
		<?= TabsWidget::widget(array_merge([
			'items'=>$this->params['navTabs'],
			'options'=>['class'=>'nav-header'],
			'itemOptions'=>['class'=>'px-5'],	//делаем такой же отступ как в шапке
		],$this->params['tabsParams']??[])); ?>
	<?php } elseif (isset($this->params['headerContent'])) { ?>
		<div class="nav-header">
			<?= $crumbsBar ?>
			<?= Alert::widget() ?>
			<?= $docsPanelBlock ?>
			<div class="px-5"><?= $this->params['headerContent'] ?></div>
		</div>
		<div class="<?= $containerClass ?>">
			<?= $content ?>
		</div>
	<?php } else { ?>
		<div class="<?= $containerClass ?>">
			<?= $crumbsBar ?>
			<?= Alert::widget() ?>
			<?= $docsPanelBlock ?>
			<?= $content ?>
		</div>
	<?php } ?>

</div>

<footer class="footer">
	<div class="container container-large">
		<span class="float-start">&copy; Инвентаризация <?= date('Y') ?></span>

		<span class="float-end"><?= Yii::t('yii', 'Powered by {yii}', [
				'yii' => '<a href="https://www.yiiframework.com/" rel="external">' . Yii::t('yii', 'Yii Framework') . '</a>',
			]) ?></span>
	</div>
</footer>

<?php
$js = <<<TXT
function(event, data, status, xhr, selector) {
    console.log('Got modal commit ('+status+')');
    //console.log(selector);
	if (status!=='success') {
	    if (data) {
			$(this)
				.find('div.modal-body')
				.html(data);
			let h1=$(this).find('h1');
			if (h1.length) {
				let title=h1[0].innerHTML;
				$(this).find('.modal-title').first().html(title);
				h1.slice(0).remove();
			}
	    }
		$(this)
			.find('div.for-alert')
			.html('<div class="alert alert-danger alert-dismissible fade show" role="alert">'+
				'Не удалось сохранить'+
				'<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'+
			'</div>').show();
	} else {
		if (selector.attr('data-update-element') && selector.attr('data-update-url')) {
			console.log('url:'+selector.attr('data-update-url'));
			$.ajax({
				url: selector.attr('data-update-url'),
				success: function(data,status,xhr) {
					$(selector.attr('data-update-element')).replaceWith(data);
				}
			});
		}
		
		if (selector.attr('data-click-on-submit')) {
			$(selector.attr('data-click-on-submit')).click();
		}

		//generic-хук: вызвать именованную JS-функцию с ответом сервера
		//(AJAX create/update возвращает модель JSON - см. готчу двойной обёртки [[model]]);
		//используется пикером типов доступа (views/access-types/_picker.php)
		if (selector.attr('data-call-on-submit')) {
			let callOnSubmit=window[selector.attr('data-call-on-submit')];
			if (typeof callOnSubmit==='function') callOnSubmit(data);
		}

		if (selector.attr('data-reload-page-on-submit')) {
		    console.log('reloading page')
			window.location.reload();
		}

		if (selector.attr('data-modal-pjax-reload')) {
		    let \$pjaxContainer=$(selector).closest('div[data-pjax-container]');
		    //console.log(\$pjaxContainer);
		    if (\$pjaxContainer.length) {
		        let pjaxId='#'+\$pjaxContainer.attr('id');
			    console.log('reloading pjax '+pjaxId);
		        $.pjax.reload({container : pjaxId, timeout : 1000 });
		    } else {
		        console.log('failed found pjax container. reloading page :(')
				window.location.reload();
		    }
		}

		$(this).modal('toggle');
	}
}
TXT;

/*
 * Модалок две: клик по ссылке open-in-modal-form делает окну modal('toggle'), поэтому ссылка
 * ВНУТРИ уже открытой модалки (напр. «+» пикера типов доступа в форме ACE) на том же окне
 * закрывала бы его вместо открытия формы. Ссылки из основной модалки открываются во вложенной
 * (поверх основной, без собственного backdrop - затемнение в site.css)
 */
$modalLoaders=[
	'modal_form_loader'=>'a.open-in-modal-form:not(.modal a)',
	'modal_form_loader_nested'=>'#modal_form_loader a.open-in-modal-form',
];
foreach ($modalLoaders as $modalLoaderId=>$modalLoaderSelector) {
	echo ModalAjax::widget([
		'id' => $modalLoaderId,
		'bootstrapVersion' => ModalAjax::BOOTSTRAP_VERSION_5,
		'header' => 'Правка',

		'selector' => $modalLoaderSelector,
		'ajaxSubmit' => true, // Submit the contained form as ajax, true by default
		'size' => ModalAjax::SIZE_EXTRA_LARGE,
		'options' => ['class' => 'header-secondary text-black text-left',],
		'clientOptions'=>['backdrop'=> $modalLoaderId==='modal_form_loader'?'static':false,],
		'autoClose' => true,
		'events'=>[
			ModalAjax::EVENT_MODAL_SHOW => new JsExpression("
				function(event, data, status, xhr, selector) {
					selector.addClass('modal-open');
					let h1=$(this).find('h1');
					if (h1.length) {
						let title=h1[0].innerHTML;
						$(this).find('.modal-title').first().html(title);
						h1.slice(0).remove();
					}
					// AJAX не передаёт фрагмент URL: открываем раздел справки внутри загруженной модалки.
					const hash = selector?.[0]?.hash;
					if (hash && $(this).find('.docs-page').length) {
						let anchor;
						try { anchor = decodeURIComponent(hash.slice(1)); } catch (_) { return; }
						const target = $(this).find('.docs-page [id]').toArray().find(el => el.id === anchor);
						if (target) requestAnimationFrame(() => {
							target.scrollIntoView({block:'center'});
							target.classList.add('doc-anchor-highlight');
						});
					}
				}
			"),
			ModalAjax::EVENT_MODAL_SHOW_COMPLETE => new JsExpression("
	            function(event, xhr, textStatus) {
	                if (xhr.status == 403) {
	                	$(this).addClass('border-danger');
	                	$(this).find('div.modal-header').addClass('card-header bg-danger');
	                	$(this).find('.modal-title').first().html('Error');
	                	$(this).find('div.modal-body').html('Доступ к этой операции отсутствует');
	                }
	            }
			"),
			ModalAjax::EVENT_BEFORE_SUBMIT => new JsExpression("
				function(event, data, status, xhr, selector) {
					let \$disable=$(this).find('div.disable-on-submit');
					if (\$disable.length) {
						\$disable.find('*').attr('disabled',1);
					}
					let \$spinnerButtons=$(this).find('button.spinner-on-submit');
					if (\$spinnerButtons.length) {
						\$spinnerButtons.append(' <span class=\"spinner-border spinner-border-sm\" role=\"status\" aria-hidden=\"true\"></span>');
					}
				}
			"),
			ModalAjax::EVENT_MODAL_SUBMIT => new JsExpression($js),
			//ModalAjax::EVENT_MODAL_SUBMIT_COMPLETE => new \yii\web\JsExpression($js3),
		],
	]);
	//ModalAjax регистрирует цепочку jQuery(...).on(...) без завершающей «;», а следующий скрипт
	//(инициализация очередной модалки) начинается со скобки - без разделителя JS склеит их в вызов функции
	$this->registerJs(';',View::POS_READY,'modal-loader-separator-'.$modalLoaderId);
}

$this->endBody();

$js = <<<JS
//закрытие вложенной модалки снимает с body класс modal-open, хотя основная еще открыта - возвращаем
jQuery('#modal_form_loader_nested').on('hidden.bs.modal',function(){
	if (jQuery('.modal.show').length) jQuery('body').addClass('modal-open');
});

//$('.modal').removeAttr('tabindex'); //иначе не будет работать поиск в виджетах Select2

//более универсальный фикс
//https://github.com/kartik-v/yii2-widget-select2/issues/341
bootstrap.Modal.prototype._initializeFocusTrap = function () {
    return {
        activate: function () { },
        deactivate: function () { }
    }
};
JS;
$this->registerJs($js, View::POS_END);


?>
</body>
</html>
<?php $this->endPage() ?>
