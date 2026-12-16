const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const vm = require('node:vm');

test('releasing before the next frame saves only a visible split change', () => {
    const source = fs.readFileSync(__dirname + '/../public/js/compose-dock.js', 'utf8');
    const handlers = {};
    const attrs = new Map();
    const bar = {
        setAttribute: attrs.set.bind(attrs), getAttribute: attrs.get.bind(attrs),
        getClientRects: () => [{}], setPointerCapture() {},
        addEventListener(type, handler) { handlers[type] = handler; },
    };
    let stored = '65';
    let width = 1000;
    const pane = { getBoundingClientRect: () => ({ width: width / 2 }) };
    const splitter = vm.runInNewContext(
        source.slice(source.indexOf('const splitKey'), source.indexOf('function stickyEdge')) + 'createSplitter(state)',
        {
            state: { left: { style: { setProperty() {} } }, entry: { dataset: {} }, history: pane, panel: pane },
            document: { createElement: () => bar },
            getComputedStyle: () => ({ fontSize: '16px', direction: 'ltr' }),
            sessionStorage: { getItem: () => stored, setItem(key, value) { stored = value; } },
            requestAnimationFrame: () => 1, cancelAnimationFrame() {},
        },
    );
    function drag(clientX) {
        handlers.pointerdown({ pointerId: 1, button: 0, isPrimary: true, clientX: 0, preventDefault() {} });
        handlers.pointermove({ pointerId: 1, clientX });
        handlers.pointerup({ pointerId: 1 });
    }
    splitter.fit();
    assert.equal(attrs.get('aria-valuenow'), '52');
    drag(2);
    assert.equal(stored, '65');
    width = 1600;
    splitter.fit();
    assert.equal(attrs.get('aria-valuenow'), '65');
    drag(-80);
    assert.equal(stored, '60');
});
