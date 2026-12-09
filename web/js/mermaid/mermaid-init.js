/** Ставит диаграмму в очередь на показ и передаёт готовый SVG обработчику виджета. */
const renderMermaidWhenVisible = (() => {
	const callbacks = new WeakMap();
	let renderer;

	/** Загружает общую библиотеку при первом показе и рисует диаграмму в теме ARMS. */
	async function render(element) {
		try {
			renderer ??= import('./mermaid-12.4.0.min.js').then(({default: mermaid}) => {
				const dark = document.documentElement.dataset.bsTheme === 'dark';
				mermaid.initialize({startOnLoad: false, securityLevel: 'strict', theme: dark ? 'dark' : 'neutral'});
				return mermaid;
			});
			const mermaid = await renderer;
			if (!element.isConnected) return;
			if (!element.hasAttribute('data-processed')) await mermaid.run({nodes: [element]});
			callbacks.get(element)?.(element);
		} catch (error) {
			console.error('Ошибка отрисовки Mermaid', error);
		}
	}

	// В скрытой вкладке размеры текста ещё недоступны для раскладки SVG.
	const observer = new IntersectionObserver(entries => {
		for (const entry of entries) {
			if (!entry.isIntersecting) continue;
			observer.unobserve(entry.target);
			render(entry.target);
		}
	});
	return (element, afterRender) => {
		if (callbacks.has(element)) return;
		callbacks.set(element, afterRender);
		observer.observe(element);
	};
})();

/** Готовит блоки Mermaid из Markdown встроенной справки. */
function initMarkdownMermaid() {
	document.querySelectorAll('pre > code.mermaid').forEach(code => {
		const diagram = document.createElement('div');
		diagram.className = 'mermaid';
		diagram.textContent = code.textContent;
		code.parentElement.replaceWith(diagram);
	});
	document.querySelectorAll('div.mermaid').forEach(diagram => renderMermaidWhenVisible(diagram));
}

if (document.readyState === 'loading') {
	document.addEventListener('DOMContentLoaded', initMarkdownMermaid, {once: true});
} else {
	initMarkdownMermaid();
}
