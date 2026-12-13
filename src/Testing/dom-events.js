(elements, [id, name]) => {
    if (window !== window.top) throw new Error('DOM event observation requires the main document.');
    const one = (nodes, label) => {
        if (nodes.length !== 1 || !nodes[0].isConnected) throw new Error('Expected one connected DOM event ' + label + ', found ' + nodes.length);
        if (nodes[0].getRootNode() !== document) throw new Error('DOM event ' + label + ' is inside a shadow root. Observe the host for composed events.');
        return nodes[0];
    };
    const origin = one(elements, 'origin');
    const points = [];
    const records = [];
    const current = new WeakMap();
    const controller = new AbortController();
    const listen = (node, listener, capture) => node.addEventListener(name, listener, {
        capture, passive: true, signal: controller.signal,
    });

    // Keep only plain JSON data. Do not call application getters or toJSON methods.
    let budget = 100000;
    const copy = (value, ancestors = new Set()) => {
        budget -= typeof value === 'string' ? value.length + 1 : 1;
        if (budget < 0) throw new Error('DOM event detail budget exceeded.');
        if (value === null || typeof value === 'boolean' || typeof value === 'string' || Number.isFinite(value)) return value;
        const array = Array.isArray(value);
        if (typeof value !== 'object' || ancestors.size >= 20 || ancestors.has(value)
            || (!array && ![null, Object.prototype].includes(Object.getPrototypeOf(value)))
            || Object.getOwnPropertySymbols(value).length) {
            throw new Error('DOM event detail must be acyclic JSON data, at most 20 levels deep.');
        }
        const result = array ? [] : Object.create(null);
        ancestors.add(value);
        for (const [key, property] of Object.entries(Object.getOwnPropertyDescriptors(value))) {
            if (array && key === 'length') continue;
            if (!property.enumerable || !('value' in property) || (array && key !== String(result.length))) {
                throw new Error('Unsupported DOM event detail property.');
            }
            budget -= key.length;
            result[key] = copy(property.value, ancestors);
        }
        if (array && value.length !== result.length) throw new Error('Sparse arrays in DOM event detail are unsupported.');
        ancestors.delete(value);
        return result;
    };

    let error;
    const capture = event => {
        // Redispatching the same Event must always start a new occurrence.
        current.delete(event);
        if (event.target !== origin || error) return;
        try {
            if (records.length >= 1000) throw new Error('DOM event observation exceeded 1000 dispatches.');
            const record = {
                index: records.length, type: name, bubbles: event.bubbles,
                cancelable: event.cancelable, composed: event.composed, visits: [],
            };
            if (event instanceof CustomEvent) record.detail = copy(event.detail);
            records.push(record);
            current.set(event, record);
        } catch (failure) {
            error = String(failure);
        }
    };

    // A remove-and-reinsert can otherwise produce a misleading empty observation.
    const watched = new Set([origin]);
    const changes = new MutationObserver(mutations => {
        for (const {removedNodes} of mutations) {
            for (const node of removedNodes) {
                for (const target of watched) {
                    if (node.contains(target)) error = 'Detached DOM event origin or observation point.';
                }
            }
        }
    });
    const stop = () => {
        changes.disconnect();
        controller.abort();
        delete window[id];
    };
    const detached = () => [...watched].some(node => node.getRootNode() !== document);
    window[id] = {
        add(nodes, point, target, capture) {
            const node = target === 'window' ? window : target === 'document' ? document : one(nodes, point);
            points.push({point, node, capture});
            if (node instanceof Element) watched.add(node);
        },
        start() {
            if (detached()) throw new Error('Detached DOM event origin or observation point.');
            changes.observe(document, {subtree: true, childList: true});
            listen(window, capture, true);
            for (const {point, node, capture} of points) {
                listen(node, event => {
                    const phase = [null, 'capture', 'target', 'bubble'][event.eventPhase];
                    current.get(event)?.visits.push({point, phase, defaultPrevented: event.defaultPrevented});
                }, capture);
            }
        },
        finish() {
            stop();
            if (detached()) return 'Detached DOM event origin or observation point.';
            return error || records;
        },
        stop,
    };
    window.addEventListener('pagehide', stop, {once: true, signal: controller.signal});
}
