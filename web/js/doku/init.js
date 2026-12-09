/** Добавляет ссылку на карточку и штатную подсказку ARMS к элементу готового SVG. */
function dokuWikiLinkElement(element, data) {
    if (!data || !/^https?:\/\//i.test(data.href)) return;
    let anchor = element.parentElement;
    if (anchor.localName !== 'a') {
        anchor = document.createElementNS(element.namespaceURI, 'a');
        element.replaceWith(anchor);
        anchor.appendChild(element);
    }
    anchor.setAttribute('href', data.href);
    anchor.setAttribute('data-pjax', '0'); // Карточку открываем целиком, в том числе из вкладок PJAX.
    const tooltip = data.qtip_ajxhrf;
    if (tooltip) anchor.setAttribute('qtip_ajxhrf', tooltip);
    const text = data.qtip_b64ttip ? Base64.decode(data.qtip_b64ttip) : data.qtip_ttip;
    if (text) {
        // Tooltipster принимает HTML; из статической подсказки оставляем только текст.
        const template = document.createElement('template');
        template.innerHTML = text;
        anchor.setAttribute('qtip_ttip', jQuery('<div>').text(template.content.textContent).html());
    }
    if (tooltip || text) {
        for (const attr of ['qtip_side', 'qtip_theme']) {
            if (data[attr]) anchor.setAttribute(attr, data[attr]);
        }
        attach_qTip(jQuery(anchor));
    }
}

/** Привязывает карточки ARMS к готовым узлам и подписям связей одной схемы. */
function dokuWikiBindDiagram(diagram, template) {
    const links = new Map(Object.entries(JSON.parse(template.dataset.links)));
    const edges = new Map(Object.entries(JSON.parse(template.dataset.edges || '{}')));
    diagram.querySelectorAll('svg g.node').forEach(node => {
        const key = Array.from(node.classList).find(name => links.has(name));
        dokuWikiLinkElement(node, links.get(key));
    });
    diagram.querySelectorAll('svg g.edgeLabel g.label[data-id]').forEach(label => {
        dokuWikiLinkElement(label, links.get(edges.get(label.dataset.id)));
    });
}

/** Находит новые схемы в виджетах, в том числе после повторной загрузки фрагмента по AJAX. */
function dokuWikiInitDiagrams() {
    document.querySelectorAll('.dokuwiki').forEach(widget => {
        let template = null;
        widget.querySelectorAll('template.inventory-mermaid-links, span.mermaid, span.mermaidlocked').forEach(element => {
            if (element.localName === 'template') {
                template = element;
                return;
            }
            if (element.matches('span.mermaid')) {
                // У соседних схем идентификаторы рёбер могут совпадать.
                const metadata = template;
                renderMermaidWhenVisible(element, metadata ? svg => dokuWikiBindDiagram(svg, metadata) : undefined);
            }
            template = null;
        });
    });
}

/** Инициализирует содержимое, полученное виджетом ARMS от DokuWiki. */
function dokuWikiInit() {
    foldedInit();
    dokuWikiInitDiagrams();
}

// HTML из кэша уже находится на странице и не вызывает AJAX-обработчик виджета.
jQuery(dokuWikiInitDiagrams);
jQuery(document).on('pjax:end', dokuWikiInitDiagrams);
