//поскольку строки в JS иммутабельные, то создаем свою функцию замены части строки
//взято отсюда: https://stackoverflow.com/questions/1431094/how-do-i-replace-a-character-at-a-particular-index-in-javascript
String.prototype.replaceAt=function(index, replacement) {
    return this.substr(0, index) + replacement+ this.substr(index + replacement.length);
};


//удаление скана из БД и плитки из просмотра
function scansDeleteConfirm(scans_id,contracts_id) {
    if (confirm("Удалить этот скан? Операция необратима!")) $.ajax({
        url: armsUrlBase+'/scans/delete?id='+scans_id+"&contracts_id="+contracts_id,
        type: 'POST',
        success: function(data) {
            //если запрос отработался
            //console.log(data[0].id+' -> '+data[0].arm_id);
            //если нам венулся код ошибки
            if (typeof data['code'] != 'undefined'){
                //если он говорит что все ок
                if (data['code'] === '0') {
                    //удаляем картинку из странички
                    $('#scan_thumb_tile_'+scans_id).hide();
                }
            }
        }
    });
}


/*
    При бросании скана в окно документа - пытаемся вытащить информацию из имени файла скана
    подставляем имя скана в имя документа
 */
function scansFileNameChange(name){
    if (name.length > 0) {
        let contract_name= $('#contracts-name');
        let contract_date= $('#contracts-date');
        //тут попытаемся найти дату документа в скане

        let reDate0 =       /\d{2}[-/.,\s]\d{2}[-/.,\s]\d{4}[-/.,\s]/;  //дата в формате дд-мм-гггг
        let reDate0_prfx = /^\d{2}[-/.,\s]\d{2}[-/.,\s]\d{4}[-/.,\s]+/; //дата в формате дд-мм-гггг -

        let reDate1 =       /\d{4}[-/.,\s]\d{2}[-/.,\s]\d{2}[-/.,\s]/;  //дата в формате гггг-мм-дд
        let reDate1_prfx = /^\d{4}[-/.,\s]\d{2}[-/.,\s]\d{2}[-/.,\s]+/; //дата в формате гггг-мм-дд -

        let reDate2 =       /\d{6}[-/.,\s]/;   //дата в формате ггммдд
        let reDate2_prfx = /^\d{6}[-/.,\s]+/;  //дата в формате ггммдд -

        //Порядок приоритета изменен, т.к. по шаблону 0 часто находится дата в названии документа, а префикс введен вручную по шаблону 1
        //
        if (reDate1.test(name)) { //у нас есть совпадение
            console.log('redate1');
            let docDate=reDate1.exec(name)[0];
            if (contract_date.val().length === 0) contract_date.val(docDate.replaceAt(4,'-').replaceAt(7,'-'));
            if (reDate1_prfx.test(name))
                name = name.substr(reDate1_prfx.exec(name)[0].length);
        } else if (reDate0.test(name)) { //у нас есть совпадение
            console.log('redate0');
            let docDate=reDate0.exec(name)[0];
            //выставляем дату документа
            if (contract_date.val().length === 0) contract_date.val(docDate.substr(6,4)+'-'+docDate.substr(3,2)+'-'+docDate.substr(0,2));
            if (reDate0_prfx.test(name))
                name=name.substr(reDate0_prfx.exec(name)[0].length);
        } if (reDate2.test(name)) { //у нас есть совпадение
            console.log('redate2');
            let docDate=reDate2.exec(name)[0];
            yy=docDate.substr(0,2);
            mm=docDate.substr(2,2);
            dd=docDate.substr(4,2);

            //console.log(docDate);
            if (mm<13 && dd<32 && contract_date.val().length === 0) contract_date.val(20+yy+'-'+mm+'-'+dd);
            if (reDate2_prfx.test(name))
                name=name.substr(reDate2_prfx.exec(name)[0].length);
        }

        if (contract_name.val().length === 0) {

            contract_name.val(name.split('.').slice(0, -1).join('.'));


        } //else console.log(contract_name.val()+' / '+contract_name.val().length);

    }
}

//изменение списка файлов в виджете сканов
function scansFileListChange(scans){
    let files = $(scans).fileinput('getFileList'); // returns file list selected
    console.log(files);
    let file=files[0];
    if (file){
        console.log(file.name);
        scansFileNameChange(file.name);
    }
}

/*
    При сохранении формы со сканами может возникнуть ситуация, что сканы еще не загружены
    Тогда мы запускаем процедуру заливки сканов, после которой дергается этот обработчик
    Задача обработчика закрыть форму, если режим сохранения это предполагает (save/apply)
 */
function contractFormAfterScansUpload() {
    let yiiform = $('#contracts-edit-form');
    let scans=$('#contract_form_scans_input');
    if (Object.keys(scans.fileinput('getFileStack')).length === 0 ) {
        //обрабатываем окончание режима сохранения
        switch (yiiform.attr('data-submit-mode')) {
            case 'save':
                console.log('scans uploaded, closing form');
                //данные сохранились. обрабатываем завершение редактирования (разные сценарии в разных ситуациях)
                yiiform.trigger('afterSubmit');
                break;
            case 'apply':
                console.log('data applied');
                break;
            default:
                console.log('unknown save mode: ' + yiiform.attr('data-submit-mode'));
                break;
        }
    }

}


//функция обработчик применения изменений в форме редактирования документа
function contractFromApplyChanges(data){
    let yiiform = $('#contracts-edit-form');
    let save_mode = yiiform.attr('data-submit-mode');
    if (data.error === 'OK') {
        //если все сохранилось хорошо
        //экшн формы теперь обновление созданной модели, а не создание новой
        yiiform.attr('action', armsUrlBase+'/contracts/update?id=' + data.model.id);
        //сохраняем ИД созданной модели для обработчиков завершения редактирования
        $('#contract_form_model_id').val(data.model.id);

        let scans=$('#contract_form_scans_input');
        let pending_upload=scans.fileinput('getFileStack');
        let pending_count=Object.keys(pending_upload).length;
        console.log('pending upload : '+pending_count);
        if (pending_count >0 ) {
            scans.fileinput('upload');
        } else {
            //обрабатываем окончание режима сохранения
            switch (save_mode) {
                case 'save':
                    console.log('data saved, record id: ' + data.model.id);
                    //данные сохранились. обрабатываем завершение редактирования (разные сценарии в разных ситуациях)
                    yiiform.trigger('afterSubmit');
                    break;
                case 'apply':
                    console.log('data applied, record id: ' + data.model.id);
                    break;
                default:
                    console.log('unknown save mode: ' + save_mode);
                    break;
            }
        }

    } else if (data.error === 'ERROR') {
        // server validation failed
        yiiform.yiiActiveForm('updateMessages', data.validation, true); // renders validation messages at appropriate places
    } else {
        // incorrect server response
        alert('Ошибка обработки ответа!');
    }
}


function contractFormGotoViewOnSave() {
    //console.log('going view '+$('#contract_form_model_id').val());
    let new_url=window.location.protocol+'//'+window.location.host+armsUrlBase+'/contracts/view?id='+$('#contract_form_model_id').val()
    window.location=new_url;
}

/*
function contractFormSaveClick(mode) {
    //console.log('do '+mode);
    //устанавливаем режим сохранения
    //$('#contract_form_save_mode').val(mode);
    $('#contracts-edit-form').attr('data-submit-mode',mode)
    //отправляем данные
    $('#contracts-edit-form').submit();
}
*/

/** Открывает только изображения текущего блока, включая подгруженные через AJAX. */
document.addEventListener('click', function (event) {
    const link = event.target.closest('a.scan-image');
    // Сохраняем обычное открытие ссылки в новой вкладке и работу без dialog.
    if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey ||
        event.shiftKey || event.altKey || !window.HTMLDialogElement) return;
    event.preventDefault();

    const group = link.closest('.scans-thumb-tile')?.parentElement;
    const pages = group ? [...group.querySelectorAll(':scope > .scans-thumb-tile a.scan-image')]
        .filter(page => page.getClientRects().length) : [link];
    let index = pages.indexOf(link);
    const dialog = document.createElement('dialog');
    dialog.className = 'scan-viewer';
    dialog.setAttribute('aria-label', 'Просмотр изображений');
    dialog.innerHTML = '<nav>' +
        '<button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Предыдущая страница">←</button>' +
        '<span aria-live="polite"></span>' +
        '<button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Следующая страница">→</button>' +
        '<a target="_blank" rel="noopener">Оригинал</a>' +
        '<button type="button" class="btn-close" aria-label="Закрыть" autofocus></button>' +
        '</nav><img>';
    const [prev, next, close] = dialog.querySelectorAll('button');
    const image = dialog.querySelector('img');
    const counter = dialog.querySelector('span');

    /** Обновляет текущую страницу и доступные направления перехода. */
    function show(i) {
        if (i < 0 || i >= pages.length) return;
        index = i;
        const page = pages[index];
        image.alt = page.querySelector('img').alt || 'Изображение';
        // Например, TIFF браузер может показать только через подготовленную миниатюру.
        image.onerror = () => {
            image.onerror = null;
            image.src = page.querySelector('img').src;
        };
        dialog.querySelector('a').href = page.href;
        image.src = page.href;
        counter.textContent = pages.length > 1 ? (index + 1) + ' / ' + pages.length : '';
        prev.hidden = next.hidden = pages.length === 1;
        prev.disabled = index === 0;
        next.disabled = index === pages.length - 1;
    }

    prev.onclick = () => show(index - 1);
    next.onclick = () => show(index + 1);
    close.onclick = () => dialog.close();
    dialog.onkeydown = e => {
        if (e.key === 'ArrowLeft') show(index - 1);
        if (e.key === 'ArrowRight') show(index + 1);
    };
    dialog.onclick = e => {
        if (e.target === dialog) dialog.close();
    };
    dialog.onclose = () => dialog.remove();
    document.body.append(dialog);
    show(index);
    dialog.showModal();
});
