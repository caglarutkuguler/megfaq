/**
 * Product FAQ - storefront form checks.
 *
 * Field-level validation with the message under the field (aria-invalid,
 * aria-describedby, role="alert"), focus on the first wrong field, live
 * re-check while correcting, a submit lock with a busy label that is released
 * again after a back/forward navigation, and pre-filling of name / e-mail from
 * the signed-in customer that PrestaShop already exposes as prestashop.customer
 * (nothing personal is written into a cached template).
 *
 * Messages come from data-msg-* attributes on the field or on the form
 * container, so every text stays in the module's own translation files.
 * Self-contained, no jQuery, one copy per module under its own global name.
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2007-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
(function (w, d) {
    'use strict';

    var NS = 'megfaqFormCheck';
    var P = 'megfaq';
    if (w[NS]) {
        return;
    }

    var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
    var URL_RE = /^https?:\/\/[^\s\/.]+\.[^\s]+$/i;
    var PHONE = /^[0-9+().\s\/-]+$/;
    var uid = 0;

    function each(list, fn) {
        Array.prototype.forEach.call(list || [], fn);
    }

    function trim(value) {
        return String(value == null ? '' : value).replace(/^\s+|\s+$/g, '');
    }

    function fmt(text, a, b) {
        return String(text || '').replace('%1$s', a).replace('%2$s', b).replace('%s', a).replace('%d', a);
    }

    function msg(scope, el, key, fallback) {
        return (el && el.getAttribute('data-msg-' + key))
            || (scope && scope.getAttribute && scope.getAttribute('data-msg-' + key))
            || fallback || '';
    }

    function closest(el, selector) {
        while (el && el.nodeType === 1) {
            if ((el.matches || el.msMatchesSelector).call(el, selector)) {
                return el;
            }
            el = el.parentNode;
        }
        return null;
    }

    function visible(el) {
        return !!(el && (el.offsetWidth || el.offsetHeight || el.getClientRects().length));
    }

    function isChoice(el) {
        return el.type === 'radio' || el.type === 'checkbox';
    }

    function radios(scope, el) {
        return Array.prototype.filter.call(scope.querySelectorAll('input[type="radio"]'), function (r) {
            return r.name === el.name;
        });
    }

    function fields(scope) {
        return Array.prototype.filter.call(scope.querySelectorAll('input, select, textarea'), function (el) {
            return el.type !== 'hidden' && el.type !== 'submit' && el.type !== 'button' && el.type !== 'reset'
                && el.type !== 'image' && !el.disabled && el.getAttribute('tabindex') !== '-1'
                && !el.hasAttribute('data-fc-skip') && !closest(el, '[aria-hidden="true"]');
        });
    }

    /* Where the message goes: after the field, or at the end of its group. */
    function anchor(el) {
        var group = closest(el, '[data-fc-group]');
        if (group) {
            return group;
        }
        if (isChoice(el)) {
            return closest(el, '.form-check') || closest(el, 'label') || el;
        }
        return closest(el, '.input-group') || el;
    }

    function box(el, create) {
        var a = anchor(el);
        var id = a.getAttribute('data-fc-error');
        var node = id ? d.getElementById(id) : null;
        if (!node && create) {
            id = P + '-err-' + (el.id || String(el.name || 'field').replace(/[^a-z0-9_-]/gi, '')) + '-' + (++uid);
            node = d.createElement('div');
            node.id = id;
            node.className = 'invalid-feedback help-block ' + P + '-error';
            node.setAttribute('role', 'alert');
            node.hidden = true;
            if (a.hasAttribute('data-fc-group')) {
                a.appendChild(node);
            } else {
                a.parentNode.insertBefore(node, a.nextSibling);
            }
            a.setAttribute('data-fc-error', id);
        }
        return node;
    }

    function targets(scope, el) {
        return el.type === 'radio' ? radios(scope, el) : [el];
    }

    function describe(el, id, add) {
        var ids = trim(el.getAttribute('aria-describedby')).split(/\s+/).filter(function (v) {
            return v && v !== id;
        });
        if (add) {
            ids.push(id);
        }
        if (ids.length) {
            el.setAttribute('aria-describedby', ids.join(' '));
        } else {
            el.removeAttribute('aria-describedby');
        }
    }

    function setError(scope, el, text) {
        var node = box(el, true);
        node.textContent = text;
        node.hidden = false;
        each(targets(scope, el), function (t) {
            t.setAttribute('aria-invalid', 'true');
            t.classList.add('is-invalid');
            describe(t, node.id, true);
        });
        var wrap = closest(el, '.form-group');
        if (wrap) {
            wrap.classList.add('has-error');
        }
    }

    function clearError(scope, el) {
        var node = box(el, false);
        if (node) {
            node.textContent = '';
            node.hidden = true;
        }
        each(targets(scope, el), function (t) {
            t.removeAttribute('aria-invalid');
            t.classList.remove('is-invalid');
            if (node) {
                describe(t, node.id, false);
            }
        });
        var wrap = closest(el, '.form-group');
        if (wrap) {
            wrap.classList.remove('has-error');
        }
    }

    function check(scope, el) {
        var value;
        var number;
        var min;
        var max;
        var minLength;
        if (el.type === 'radio') {
            if (!el.required && !el.hasAttribute('data-fc-required')) {
                return '';
            }
            return radios(scope, el).some(function (r) { return r.checked; })
                ? '' : msg(scope, el, 'choose', msg(scope, el, 'required'));
        }
        if (el.type === 'checkbox') {
            return el.required && !el.checked ? msg(scope, el, 'consent', msg(scope, el, 'required')) : '';
        }
        if (el.type === 'file') {
            return el.required && !(el.files && el.files.length) ? msg(scope, el, 'file', msg(scope, el, 'required')) : '';
        }
        value = trim(el.value);
        if (value === '') {
            return el.required ? msg(scope, el, el.tagName === 'SELECT' ? 'choose' : 'required', msg(scope, el, 'required')) : '';
        }
        if ((el.type === 'email' || el.getAttribute('data-fc-type') === 'email') && !EMAIL.test(value)) {
            return msg(scope, el, 'email');
        }
        if (el.type === 'tel' && (!PHONE.test(value) || value.replace(/\D/g, '').length < 5)) {
            return msg(scope, el, 'phone');
        }
        if (el.type === 'url' && !URL_RE.test(value)) {
            return msg(scope, el, 'url');
        }
        if (el.type === 'number' || el.hasAttribute('data-fc-number')) {
            number = Number(value.replace(',', '.'));
            min = el.getAttribute('min');
            max = el.getAttribute('max');
            if (isNaN(number)
                || (el.hasAttribute('data-fc-integer') && Math.floor(number) !== number)
                || (min !== null && min !== '' && number < Number(min))
                || (max !== null && max !== '' && number > Number(max))) {
                if (min !== null && min !== '' && max !== null && max !== '') {
                    return fmt(msg(scope, el, 'range'), min, max);
                }
                if (min !== null && min !== '') {
                    return fmt(msg(scope, el, 'min', msg(scope, el, 'number')), min);
                }
                return msg(scope, el, 'number');
            }
        }
        minLength = parseInt(el.getAttribute('minlength'), 10);
        if (minLength > 0 && value.length < minLength) {
            return fmt(msg(scope, el, 'minlength'), minLength);
        }
        return '';
    }

    function shouldCheck(el) {
        return isChoice(el) ? visible(anchor(el)) : visible(el);
    }

    /* Validates every visible field; returns true when the form may be sent. */
    function validate(scope) {
        var first = null;
        var seen = {};
        each(fields(scope), function (el) {
            if (el.type === 'radio') {
                if (seen[el.name]) {
                    return;
                }
                seen[el.name] = true;
            }
            if (!shouldCheck(el)) {
                clearError(scope, el);
                return;
            }
            var text = check(scope, el);
            if (text) {
                setError(scope, el, text);
                first = first || el;
            } else {
                clearError(scope, el);
            }
        });
        if (first) {
            try {
                first.focus({ preventScroll: true });
            } catch (e) {
                first.focus();
            }
            if (first.scrollIntoView) {
                first.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }
        return !first;
    }

    function clearAll(scope) {
        each(fields(scope), function (el) {
            clearError(scope, el);
        });
    }

    /* Server answers keyed by field name ({"email": "..."}); returns the keys it could not place. */
    function showErrors(scope, errors) {
        var rest = [];
        var first = null;
        Object.keys(errors || {}).forEach(function (key) {
            var el = scope.querySelector('[data-fc-key="' + key + '"]') || scope.querySelector('[name="' + key + '"]');
            if (el && el.type !== 'hidden') {
                setError(scope, el, errors[key]);
                first = first || el;
            } else {
                rest.push(key);
            }
        });
        if (first) {
            first.focus();
        }
        return rest;
    }

    function lock(button, busyText) {
        if (!button || button.hasAttribute('data-fc-busy')) {
            return false;
        }
        var isInput = button.tagName === 'INPUT';
        button.setAttribute('data-fc-busy', '1');
        button.setAttribute('data-fc-label', isInput ? button.value : button.innerHTML);
        button.setAttribute('aria-busy', 'true');
        button.disabled = true;
        if (busyText) {
            if (isInput) {
                button.value = busyText;
            } else {
                button.innerHTML = '<span class="' + P + '-spinner" aria-hidden="true"></span> ';
                button.appendChild(d.createTextNode(busyText));
            }
        }
        return true;
    }

    function unlock(button) {
        if (!button || !button.hasAttribute('data-fc-busy')) {
            return;
        }
        var label = button.getAttribute('data-fc-label');
        if (button.tagName === 'INPUT') {
            button.value = label;
        } else {
            button.innerHTML = label;
        }
        button.removeAttribute('data-fc-busy');
        button.removeAttribute('data-fc-label');
        button.removeAttribute('aria-busy');
        button.disabled = false;
    }

    function prefill(scope) {
        var c = w.prestashop && w.prestashop.customer;
        if (!c || !c.is_logged) {
            return;
        }
        each((scope || d).querySelectorAll('[data-fc-prefill]'), function (el) {
            var key = el.getAttribute('data-fc-prefill');
            var value = key === 'name' ? trim((c.firstname || '') + ' ' + (c.lastname || '')) : trim(c[key]);
            if (value && !trim(el.value)) {
                el.value = value;
            }
        });
    }

    /* Live re-check: a wrong field is re-checked while it is corrected, and a
       filled field is checked once the shopper leaves it. */
    function attach(scope) {
        if (!scope || scope.hasAttribute('data-fc-ready')) {
            return scope;
        }
        scope.setAttribute('data-fc-ready', '1');
        if (scope.tagName === 'FORM') {
            scope.setAttribute('novalidate', 'novalidate');
        }
        function recheck(e) {
            var el = e.target;
            if (!el || !el.name || fields(scope).indexOf(el) === -1) {
                return;
            }
            var filled = isChoice(el) || trim(el.value) !== '';
            if (el.getAttribute('aria-invalid') === 'true' || (e.type === 'focusout' && filled)) {
                var text = check(scope, el);
                if (text) {
                    setError(scope, el, text);
                } else {
                    clearError(scope, el);
                }
            }
        }
        scope.addEventListener('input', recheck);
        scope.addEventListener('change', recheck);
        scope.addEventListener('focusout', recheck);
        prefill(scope);
        return scope;
    }

    w.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            each(d.querySelectorAll('[data-fc-busy]'), unlock);
        }
    });

    w[NS] = {
        attach: attach,
        validate: validate,
        check: check,
        setError: setError,
        clearError: clearError,
        clearAll: clearAll,
        showErrors: showErrors,
        lock: lock,
        unlock: unlock,
        prefill: prefill
    };
})(window, document);
