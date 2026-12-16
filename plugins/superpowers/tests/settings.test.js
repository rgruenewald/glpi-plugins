const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');
const vm = require('node:vm');

test('settings detect changed creation policy selects', () => {
    const option = { selected: true, defaultSelected: true };
    const creationForm = { id: 'creation-2', querySelectorAll: selector => selector === 'option' ? [option] : [] };
    const settings = new EventTarget();
    settings.dataset = { discard: 'Discard?' };
    settings.querySelectorAll = () => [creationForm];
    const window = new EventTarget();
    const document = { getElementById: () => settings };
    vm.runInNewContext(readFileSync(require.resolve('../public/js/settings.js'), 'utf8'), { document, window });
    const leave = () => window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
    assert.equal(leave(), true);
    option.selected = false;
    assert.equal(leave(), false);
    option.selected = true;
    assert.equal(leave(), true);
});

test('settings protect edits across forms, including Select2 changes without native events', () => {
    const toggle = { checked: true, defaultChecked: true };
    const globalForm = { elements: { namedItem: () => null }, querySelectorAll: () => [toggle] };
    const select = { value: '0' };
    const entityForm = { elements: { namedItem: () => select }, dataset: { template: '0' } };
    const settings = new EventTarget();
    settings.dataset = { discard: 'Discard?' };
    settings.querySelectorAll = () => [globalForm, entityForm];
    const window = new EventTarget();
    let prompts = 0;
    window.confirm = message => {
        assert.equal(message, 'Discard?');
        prompts++;
        return false;
    };
    const document = { getElementById: () => settings };
    vm.runInNewContext(readFileSync(require.resolve('../public/js/settings.js'), 'utf8'), { document, window });
    function leave() {
        return window.dispatchEvent(new Event('beforeunload', { cancelable: true }));
    }
    function submit(form) {
        const event = new Event('submit', { cancelable: true });
        Object.defineProperty(event, 'target', { value: form });
        return settings.dispatchEvent(event);
    }
    assert.equal(leave(), true);
    select.value = '10';
    assert.equal(leave(), false);
    assert.equal(submit(globalForm), false);
    assert.equal(leave(), false);
    toggle.checked = false;
    assert.equal(submit(entityForm), false);
    toggle.checked = true;
    assert.equal(submit(entityForm), true);
    assert.equal(prompts, 2);
    assert.equal(leave(), true);
    window.dispatchEvent(new Event('pageshow'));
    assert.equal(leave(), false);
    select.value = '0';
    assert.equal(leave(), true);
});
