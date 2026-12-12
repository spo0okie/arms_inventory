/** Режимы и временное раскрытие ячеек. Состояние живёт в пределах экземпляра таблицы. */
(() => {
    'use strict';
    const selector = 'th[data-wrap-default]';
    // У переноса показываем три строки и возврат на последнюю. Цвет задаёт тема кнопки.
    const modes = {
        inline: ['В строку', '<i class="fas fa-exchange-alt" aria-hidden="true"></i>'],
        wrap: ['С переносом', `<svg aria-hidden="true" width="1.25em" height="1.25em" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 5h18 M3 12h14.5a3.5 3.5 0 0 1 0 7H14 M16.5 16.5 14 19l2.5 2.5 M3 19h6"/>
        </svg>`],
        list: ['Списком', '<i class="fas fa-list-ul" aria-hidden="true"></i>']
    };

    /** Переносим существующие узлы вместе с обработчиками ссылок и сортировки. */
    function enclose(parent, className) {
        const box = document.createElement('div');
        box.className = className;
        box.append(...parent.childNodes);
        parent.append(box);
        return box;
    }

    /** Служебные кнопки не должны попадать в экспорт грида. */
    function button(parent, className, click) {
        const control = document.createElement('button');
        control.type = 'button';
        control.className = 'grid-wrap-button skip-export ' + className;
        control.innerHTML = '<i aria-hidden="true"></i>';
        control.addEventListener('click', event => {
            event.stopPropagation();
            click();
        });
        parent.append(control);
        return control;
    }

    /** Одиночная стрелка управляет ячейкой, двойная — колонкой. */
    function toggleIcon(control, expanded, label, column = false) {
        const action = expanded ? 'Свернуть' : 'Развернуть';
        control.firstChild.className = 'fas fa-' + (column ? 'angle-double-' : 'chevron-') + (expanded ? 'up' : 'down');
        control.title = action + (column ? ' столбец ' : ' ячейку ') + label;
        control.setAttribute('aria-label', control.title);
        control.setAttribute('aria-expanded', String(expanded));
    }

    /** Подсказка содержит только доступные режимы. Названия берём из фиксированного словаря. */
    function updateMode(column) {
        const {cycle, data, options, label} = column;
        const current = data.wrapMode;
        cycle.innerHTML = modes[current][1];
        cycle.classList.toggle('grid-wrap-custom', current !== data.wrapDefault);
        cycle.setAttribute('aria-label', label + '. Режим ' + modes[current][0] + '. Переключить');
        const modeTitle = mode => modes[mode][0] + (mode === data.wrapDefault ? ' (по умолчанию)' : '');
        if (typeof attach_qTip === 'function') {
            const items = options.map(mode =>
                `<li${mode === current ? ' aria-current="true"' : ''}>${modeTitle(mode)}</li>`);
            const tip = `<ul class="grid-wrap-modes">${items.join('')}</ul>`;
            const target = jQuery(cycle).attr({qtip_ttip: tip, qtip_theme: 'tooltipster-shadow tooltipster-shadow-infobox'});
            if (target.hasClass('tooltipstered')) target.tooltipster('content', tip);
            else {
                attach_qTip(target);
                // Подсказка над первой строкой не должна перехватывать клик по ячейке.
                target.tooltipster('option', 'interactive', false);
            }
        } else {
            cycle.title = options.map(mode => (mode === current ? '✓ ' : '') + modeTitle(mode)).join('\n');
        }
    }

    /** Возврат к исходному режиму снимает только персональное переопределение. */
    function cycleMode(column, draw) {
        const {data, options, cycle} = column;
        const mode = options[(options.indexOf(data.wrapMode) + 1) % options.length];
        data.wrapMode = mode;
        updateMode(column);
        draw();
        if (data.wrapSave !== '1') return;
        const wrapMode = mode === data.wrapDefault ? '' : mode;
        saveGridColumn(data.wrapTable, data.wrapColumn, {wrapMode}).done(() => {
            column.saved = mode;
        }).fail(() => {
            if (data.wrapMode !== mode || !cycle.isConnected) return;
            data.wrapMode = column.saved;
            updateMode(column);
            draw();
            window.alert('Не удалось сохранить режим столбца. Восстановлен предыдущий режим.');
        });
    }

    /** Иконки располагаются рядом со ссылкой сортировки, за пределами её области клика. */
    function makeColumn(th, draw) {
        const data = th.dataset;
        const label = th.textContent.trim();
        const options = data.wrapList === '1' ? ['inline', 'wrap', 'list'] : ['inline', 'wrap'];
        const header = enclose(th, 'grid-wrap-head');
        const caption = enclose(header, 'grid-wrap-label');
        caption.title = label;
        const column = {th, data, label, options, saved: data.wrapMode, expanded: false};
        column.cycle = button(header, 'grid-wrap-mode', () => cycleMode(column, draw));
        column.toggle = button(header, 'grid-wrap-all', () => {
            column.expanded = !column.expanded;
            draw();
        });
        updateMode(column);
        return column;
    }

    /** Временное раскрытие столбца не меняет локальный выбор для ячейки. */
    function makeCell(td, column, draw) {
        td.classList.add('grid-wrap-cell');
        const box = enclose(td, 'grid-wrap-box');
        const clip = enclose(box, 'grid-wrap-clip');
        const content = enclose(clip, 'grid-wrap-content');
        const cell = {td, column, clip, content, expanded: false};
        cell.toggle = button(box, 'grid-wrap-one', () => {
            cell.expanded = !cell.expanded;
            draw();
        });
        return cell;
    }

    /** Сначала формируем высоту строк только явно раскрытыми значениями и свёрнутыми соседями.
     * Затем замеряем уже доступное место. Раздельные проходы не чередуют запись и чтение геометрии.
     */
    function layout(columns, cells) {
        for (const column of columns) column.hasOverflow = false;
        for (const cell of cells) {
            const {column, clip, content, toggle} = cell;
            const mode = column.data.wrapMode;
            cell.open = column.expanded || cell.expanded;
            cell.single = mode === 'inline' && !cell.open;
            content.dataset.mode = cell.open && mode === 'inline' ? 'wrap' : mode;
            clip.style.maxHeight = cell.open ? 'none' : cell.single ? '1lh' : 'var(--grid-fold-height, 2lh)';
            // Сначала проверяем, помещается ли всё без кнопки. Сама кнопка не должна создавать переполнение.
            toggle.hidden = column.expanded || !cell.expanded;
        }
        for (const cell of cells) {
            const {td, content, column} = cell;
            if (!td.clientWidth) continue;
            const style = getComputedStyle(td);
            cell.height = td.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
            cell.cut = !cell.open && (content.scrollHeight > (cell.single ? cell.clip.clientHeight : cell.height) + 1
                || content.scrollWidth > content.clientWidth + 1);
            if (cell.cut || cell.expanded) column.hasOverflow = true;
        }
        for (const cell of cells) {
            if (!cell.single && !cell.open && cell.height) cell.clip.style.maxHeight = cell.height + 'px';
            cell.toggle.hidden = cell.column.expanded || (!cell.expanded && !cell.cut);
            if (!cell.toggle.hidden) toggleIcon(cell.toggle, cell.expanded, cell.column.label);
        }
        for (const column of columns) {
            toggleIcon(column.toggle, column.expanded, column.label, true);
            column.toggle.disabled = !column.expanded && !column.hasOverflow;
        }
    }

    /** Повторный замер после изменения ширины, появления вкладки и переключения архива. */
    function init(table) {
        if (!table.tHead || table.dataset.wrapReady) return;
        const headers = [...table.tHead.querySelectorAll(selector)].filter(th => th.closest('table') === table);
        if (!headers.length) return;
        table.dataset.wrapReady = '1';
        let frame;
        function draw() {
            if (frame) return;
            frame = requestAnimationFrame(() => {
                frame = null;
                if (table.offsetWidth) layout(columns, cells);
            });
        }
        const columns = headers.map(th => makeColumn(th, draw));
        const cells = [];
        for (const body of table.tBodies) {
            for (const row of body.rows) {
                // Пропускаем служебные строки, например «Нет данных» и строки группировки.
                if (row.cells.length !== headers[0].parentNode.cells.length) continue;
                for (const column of columns) {
                    const td = row.cells[column.th.cellIndex];
                    if (td && td.colSpan === 1) cells.push(makeCell(td, column, draw));
                }
            }
        }
        const observer = new ResizeObserver(entries => {
            // Kartik создаёт ручки на всю высоту контейнера. После раскрытия она меняется.
            if (entries.some(entry => entry.target === table && entry.contentRect.width)) {
                const resizer = jQuery(table).closest('[data-resizable-columns-id]').data('resizableColumns');
                if (resizer?.$handleContainer) resizer.syncHandleWidths();
            }
            draw();
        });
        observer.observe(table);
        headers.forEach(th => observer.observe(th));
        // Внутренний блок имеет естественную высоту даже при обрезке внешнего.
        cells.forEach(cell => observer.observe(cell.content));
        // В одну строку меняется только scrollWidth, ResizeObserver этого не видит.
        const archive = new MutationObserver(draw);
        table.querySelectorAll('.archived-item, .archived-row').forEach(item => {
            archive.observe(item, {attributes: true, attributeFilter: ['style']});
        });
        draw();
    }

    /** Подключаем также новые таблицы PJAX и асинхронно загруженных вкладок. */
    function scan(root) {
        if (root.matches?.('table')) init(root);
        root.querySelectorAll?.('table').forEach(init);
    }
    jQuery(() => {
        // Бандл может повторно прийти с содержимым асинхронной вкладки.
        if (document.body.dataset.gridWrapReady) return;
        document.body.dataset.gridWrapReady = '1';
        scan(document);
        new MutationObserver(changes => {
            for (const change of changes) change.addedNodes.forEach(scan);
        }).observe(document.body, {subtree: true, childList: true});
    });
})();
