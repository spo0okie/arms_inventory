/** Записи одной колонки выполняем по очереди, чтобы быстрые клики не затёрли ширину или режим. */
function saveGridColumn(table, column, data) {
    const key = JSON.stringify([table, column]);
    const queue = saveGridColumn.queue ??= new Map();
    const send = () => jQuery.ajax({
        type: 'POST',
        url: armsUrlBase + '/ui-tables-cols/set?' + jQuery.param({table, column}),
        data
    });
    const request = (queue.get(key) || jQuery.when()).then(send, send);
    queue.set(key, request);
    request.always(() => {
        if (queue.get(key) === request) queue.delete(key);
    });
    return request;
}

/** Плагин передаёт ключ вида kv-2364-arms-index-place. Пользователя определяет сервер. */
function persistResizeColumn(key, value) {
    const parts = /^kv-([^-]+)-(.+)-([^-]+)$/.exec(key);
    if (!parts || parts[1] === 'guest' || !Number.isFinite(value)) return;
    saveGridColumn(parts[2], parts[3], {value});
}
