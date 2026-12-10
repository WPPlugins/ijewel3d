/*
 * iJewel 3D for WooCommerce: a configurator product in the theme's style (setting "Look on your store"), as the iJewel
 * Shopify app's ijewel-builder.js. The configurator runs in the 3D in the gallery's place (the Drive's embed page);
 * its choices are drawn above the product's Add to cart in the theme's look (printed with the page from the product's
 * saved choices, so they show at once), and drive the configurator over the embed's postMessage bridge (protocol 2:
 * {source: 'ijewel', v: 2, id, method, params}).
 *
 * The price shown is the store's own answer for the build (wc-ajax=ijewel_3d_price: the server checks the build and
 * asks iJewel, as the cart will). The form carries only the build (ijewel_state); the cart prices it again on the
 * server. Add to cart waits until the build has its price and every step the configurator marks required is chosen.
 * Then the form goes as WooCommerce sends it, and the theme's own handlers do not see its click or its submit: a
 * theme's own "AJAX add to cart" (Uncode and others) would send it without the build.
 */
(function () {
  'use strict';

  const core = window.Ijewel3dCore;
  const configElement = document.getElementById('ijewel3d-config');
  if (!core || !configElement || window.ijewel3dBuilderMounted) {
    return;
  }
  let config;
  try {
    config = JSON.parse(configElement.textContent || '{}');
  } catch (error) {
    return;
  }
  if (!config.configurator || config.look !== 'theme') {
    return;
  }
  window.ijewel3dBuilderMounted = true;
  document.documentElement.classList.add('ijv-builder');
  const data = configElement.dataset;
  const label = {
    choose: data.labelChoose || 'Choose',
    chooseFirst: data.labelChooseFirst || 'Please choose %s first.',
    unpriced: data.labelUnpriced || 'This item cannot be priced right now. Please try again in a moment, or contact us.',
    retry: data.labelRetry || 'Try again',
    unavailable: data.labelUnavailable || 'This item cannot be ordered online right now. Please contact us.',
    onRequest: data.labelOnRequest || 'Price on request. Please contact us to order this design.',
    blocked: data.labelBlocked || 'Not available with the other choices',
    moved: data.labelMoved || 'Also changed, so it can be made:',
  };

  let axes = null;
  let selection = {};
  let state = '';
  let missing = [];
  let asked = '';
  // {pending} → {text, sku} | {unpriced} | {onRequest} | {failed}
  let price = { pending: true };
  let note = '';
  let priceSeq = 0;
  let pending = null;

  // ---- The bridge to the embed ----------------------------------------------------------------------------

  let nextId = 0;
  const asks = new Map();

  function frame() {
    const element = document.querySelector('.ijv-config-stage iframe');
    return element ? element.contentWindow : null;
  }

  function ask(method, params) {
    const target = frame();
    if (!target) {
      return Promise.reject(new Error('no 3D yet'));
    }
    return new Promise((resolve, reject) => {
      const id = 'ijv-' + (++nextId);
      asks.set(id, { resolve: resolve, reject: reject });
      target.postMessage({ source: 'ijewel', v: 2, id: id, method: method, params: params || {} }, core.ORIGIN);
      window.setTimeout(() => {
        if (asks.has(id)) {
          asks.delete(id);
          reject(new Error('the 3D did not answer'));
        }
      }, 15000);
    });
  }

  window.addEventListener('message', (event) => {
    const message = event.data;
    if (event.origin !== core.ORIGIN || !message || message.source !== 'ijewel' || message.v !== 2 || event.source !== frame()) {
      return;
    }
    if (typeof message.event === 'string') {
      if (message.event === 'ready' || message.event === 'selection:changed') {
        refresh();
      }
      return;
    }
    const waiting = asks.get(message.id);
    if (waiting) {
      asks.delete(message.id);
      if (message.error) {
        waiting.reject(new Error(message.error.message || message.error.code || 'error'));
      } else {
        waiting.resolve(message.result);
      }
    }
  });

  // The steps as the embed names them (the configurator's own language), with the names of the shopper's language
  // where the configurator has them (config.names: {step: {label, options: {option: label}}}).
  function translated(list) {
    const names = config.names || {};
    return (list || []).map((axis) => {
      const words = axis && names[axis.key];
      if (!words) {
        return axis;
      }
      const options = words.options || {};
      return Object.assign({}, axis, {
        label: words.label || axis.label,
        options: (axis.options || []).map((option) => (options[option.key] ? Object.assign({}, option, { label: options[option.key] }) : option)),
      });
    });
  }

  async function refresh() {
    try {
      const [nextAxes, nextSelection, nextState, nextMissing] = await Promise.all([
        ask('getAxes'), ask('getSelection'), ask('getState'), ask('getMissing').catch(() => []),
      ]);
      const changed = nextState !== state;
      axes = translated(nextAxes);
      // A stage that showed after the 5-second check: the item can be ordered after all.
      if (note === label.unavailable) {
        note = '';
      }
      selection = nextSelection || {};
      state = nextState || '';
      missing = Array.isArray(nextMissing) ? nextMissing : [];
      render();
      if (changed || price.failed || price.stale) {
        refreshPrice();
      }
      if (pending) {
        const choice = pending;
        pending = null;
        pick(choice.axis, choice.option);
      }
    } catch (error) {
      // Not up yet: its "ready" event calls again.
    }
  }

  // The embed's "ready" may come before this page listened: ask until it answers. The choices run in the 3D stage:
  // without it after 5 seconds (a theme or another plugin printed its own product gallery; a stage that shows a moment
  // late still counts), nothing could ever answer, so say so to the shopper and in the console.
  let tries = 0;
  const opener = window.setInterval(() => {
    tries += 1;
    const staged = !!frame();
    if (axes || (!staged && tries >= 10) || tries > 120) {
      window.clearInterval(opener);
      if (!staged) {
        console.warn('iJewel 3D: this configurator product has no 3D stage (.ijv-config-stage iframe), so its choices cannot work. The theme or another plugin printed its own product gallery in place of the plugin\'s (WooCommerce template single-product/product-image.php).');
      }
      if (!axes) {
        price = {};
        note = label.unavailable;
        render();
      }
    } else if (staged) {
      refresh();
    }
  }, 500);

  // ---- The choices --------------------------------------------------------------------------------------------

  const box = () => document.querySelector('.ijv-builder-box');
  const form = () => {
    const owner = box();
    const scope = (owner && owner.closest('.summary, .entry-summary, .wp-block-woocommerce-add-to-cart-form, .product')) || document;
    return scope.querySelector('form.cart') || document.querySelector('form.cart');
  };
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // A step as it shows: its visible options, whether it waits for the shopper's choice, its current option, and whether
  // its tiles have pictures (the option's icon or colour) or only names.
  function stepOf(axis) {
    const options = axis.options.filter((option) => option.state !== 'hidden');
    const open = missing.indexOf(axis.key) >= 0;
    return {
      options: options,
      open: open,
      current: open ? null : options.find((option) => option.key === selection[axis.key]),
      visual: options.some((option) => option.icon || option.swatch),
    };
  }

  function tileOf(axis, step, option) {
    const blocked = option.state === 'blocked' || option.state === 'no-file';
    return {
      blocked: blocked,
      selected: !step.open && option.key === selection[axis.key],
      hint: blocked ? (option.reason || label.blocked) : option.label,
      kind: !step.visual ? 'text' : option.icon ? 'icon' : 'swatch',
    };
  }

  function chosenText(step) {
    return step.current ? step.current.label : step.open ? label.choose : '';
  }

  function legendHtml(axis, step) {
    return esc(axis.label) + ': <span>' + esc(chosenText(step)) + '</span>';
  }

  // The steps and tiles the choices draw: [[step key, ["option key:kind"]]].
  function layout() {
    return JSON.stringify(axes.filter((axis) => axis.active !== false).map((axis) => {
      const step = stepOf(axis);
      return [axis.key, step.options.map((option) => option.key + ':' + tileOf(axis, step, option).kind)];
    }));
  }

  // The same, as the box shows it now (printed with the page, or drawn before).
  function drawnLayout(container) {
    const kind = (tile) => (tile.querySelector('.ijv-tile__icon') ? 'icon' : tile.querySelector('.ijv-tile__swatch') ? 'swatch' : 'text');
    return JSON.stringify(Array.prototype.map.call(container.querySelectorAll('.ijv-axis'), (fieldset) => [fieldset.dataset.axis,
      Array.prototype.map.call(fieldset.querySelectorAll('.ijv-tile'), (tile) => tile.dataset.option + ':' + kind(tile))]));
  }

  // The choices follow each click in place; they are drawn anew only when the steps or their options change.
  function render() {
    const container = box();
    if (!container) {
      return;
    }
    if (!axes) {
      container.querySelectorAll('.ijv-builder__status').forEach((element) => element.remove());
      container.insertAdjacentHTML('beforeend', statusHtml());
      updateBuyable();
      return;
    }
    if (layout() === drawnLayout(container)) {
      update(container);
    } else {
      container.innerHTML = draw();
    }
    syncPrice();
    syncForm();
    updateBuyable();
  }

  function draw() {
    const html = [];
    axes.forEach((axis) => {
      if (axis.active === false) {
        return;
      }
      const step = stepOf(axis);
      html.push('<fieldset class="ijv-axis' + (step.open && axis.key === asked ? ' is-missing' : '') + '" data-axis="' + esc(axis.key) + '"><legend class="ijv-axis__label">' + legendHtml(axis, step) + '</legend><div class="ijv-axis__options">');
      step.options.forEach((option) => {
        const tile = tileOf(axis, step, option);
        html.push('<button type="button" class="ijv-tile' + (step.visual ? '' : ' ijv-tile--text') + (tile.selected ? ' is-on' : '') + (tile.blocked ? ' is-off' : '') + '" data-axis="' + esc(axis.key) + '" data-option="' + esc(option.key) + '" aria-pressed="' + (tile.selected ? 'true' : 'false') + '" title="' + esc(tile.hint) + '"' + (tile.blocked ? ' aria-disabled="true"' : '') + '>'
          + (tile.kind === 'icon' ? '<img class="ijv-tile__icon" src="' + esc(option.icon) + '" alt="" width="40" height="40">'
            : tile.kind === 'swatch' ? '<i class="ijv-tile__swatch"' + (option.swatch ? ' style="background:' + esc(option.swatch) + '"' : '') + '></i>' : '')
          + '<span>' + esc(option.label) + '</span></button>');
      });
      html.push('</div></fieldset>');
    });
    html.push(statusHtml());
    return html.join('');
  }

  function update(container) {
    const byKey = new Map(axes.map((axis) => [axis.key, axis]));
    container.querySelectorAll('.ijv-axis').forEach((fieldset) => {
      const axis = byKey.get(fieldset.dataset.axis);
      const step = stepOf(axis);
      const options = new Map(step.options.map((option) => [option.key, option]));
      fieldset.classList.toggle('is-missing', step.open && axis.key === asked);
      const legend = fieldset.querySelector('.ijv-axis__label');
      if (legend && legend.textContent !== axis.label + ': ' + chosenText(step)) {
        legend.innerHTML = legendHtml(axis, step);
      }
      fieldset.querySelectorAll('.ijv-tile').forEach((element) => {
        const option = options.get(element.dataset.option);
        const tile = tileOf(axis, step, option);
        element.classList.toggle('is-on', tile.selected);
        element.classList.toggle('is-off', tile.blocked);
        element.setAttribute('aria-pressed', tile.selected ? 'true' : 'false');
        element.title = tile.hint;
        if (tile.blocked) {
          element.setAttribute('aria-disabled', 'true');
        } else {
          element.removeAttribute('aria-disabled');
        }
        const name = element.querySelector('span');
        if (name && name.textContent !== option.label) {
          name.textContent = option.label;
        }
        const icon = element.querySelector('.ijv-tile__icon');
        if (icon && icon.getAttribute('src') !== option.icon) {
          icon.setAttribute('src', option.icon);
        }
        const swatch = element.querySelector('.ijv-tile__swatch');
        if (swatch) {
          swatch.style.background = option.swatch || '';
        }
      });
    });
    container.querySelectorAll('.ijv-builder__status').forEach((element) => element.remove());
    container.insertAdjacentHTML('beforeend', statusHtml());
  }

  function statusHtml() {
    const text = price.text ? price.text : price.pending ? '…' : '';
    return '<div class="ijv-builder__status"><p class="ijv-builder__price">' + text + '</p><p class="ijv-builder__note">' + esc(note) + '</p>'
      + (price.failed ? '<button type="button" class="ijv-retry">' + esc(label.retry) + '</button>' : '') + '</div>';
  }

  // The theme's price of the product shows the build's price: wherever the theme prints it, the plugin marks it
  // (.ijv-price, from WooCommerce's price of the product: the summary, the Price block, a page builder's price module);
  // a theme that prints it some other way, in the summary or the Price block. Then the choices print no second one. A
  // build that cannot be priced hides it: the product's base price is not this build's.
  function syncPrice() {
    const off = !price.text && !price.unpriced && !price.pending;
    const owner = box();
    const scope = (owner && owner.closest('.product, .wp-block-group, main')) || document;
    let shown = 0;
    const show = (element) => {
      element.style.visibility = off ? 'hidden' : '';
      if (price.text) {
        element.innerHTML = price.text;
      }
      // Also while a new price is asked: the choices' own price line would come and go on each click, and move the
      // Add to cart below it.
      shown += element.offsetParent ? 1 : 0;
    };
    document.querySelectorAll('.ijv-price[data-ijewel-product="' + Number(config.product) + '"]').forEach((element) => {
      if (!element.closest('.ijv-builder-box')) {
        show(element);
      }
    });
    scope.querySelectorAll('.summary p.price, .entry-summary p.price, .wp-block-woocommerce-product-price .wc-block-components-product-price').forEach((element) => {
      if (element.closest('.ijv-builder-box, .related, .upsells, .wc-block-product-template') || element.querySelector('.ijv-price')) {
        return;
      }
      show(element);
    });
    if (owner) {
      owner.classList.toggle('ijv-theme-price', shown > 0);
    }
  }

  function syncForm() {
    const target = form();
    if (!target) {
      return;
    }
    let input = target.querySelector('input[name="ijewel_state"]');
    if (!input) {
      input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'ijewel_state';
      target.appendChild(input);
    }
    input.value = buyable() ? state : '';
  }

  async function refreshPrice() {
    const n = ++priceSeq;
    if (!state) {
      return;
    }
    price = { pending: true };
    render();
    let answer = null;
    try {
      const body = new URLSearchParams({ product: String(config.product), state: state });
      const res = await fetch(config.priceUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() });
      answer = await res.json().catch(() => null);
    } catch (error) {
      answer = null;
    }
    if (n !== priceSeq) {
      return;
    }
    if (answer && answer.ok) {
      price = { text: answer.html, sku: answer.sku || '' };
      if (note === label.unpriced || note === label.onRequest) {
        note = '';
      }
    } else if (answer && answer.code === 'on_request') {
      price = { onRequest: true };
      note = label.onRequest;
    } else if (answer && answer.code === 'revision') {
      price = { failed: true };
      note = answer.message;
    } else {
      price = { failed: true };
      note = (answer && answer.message) || label.unpriced;
    }
    render();
  }

  // ---- Buying ---------------------------------------------------------------------------------------------

  function buyable() {
    return !!(axes && state && price.text && !missing.length);
  }

  function updateBuyable() {
    const target = form();
    if (target) {
      target.classList.toggle('ijv-unpriced', !buyable());
      const input = target.querySelector('input[name="ijewel_state"]');
      if (input) {
        input.value = buyable() ? state : '';
      }
    }
  }

  function askChoice() {
    if (!axes || !missing.length) {
      return;
    }
    const axis = axes.find((item) => item.key === missing[0]);
    asked = missing[0];
    note = label.chooseFirst.replace('%s', axis ? axis.label : missing[0]);
    render();
    const row = box() && box().querySelector('.ijv-axis.is-missing');
    if (row) {
      row.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
  }

  async function pick(axisKey, optionKey) {
    note = '';
    asked = '';
    // The shown build's price ends with the click: nothing is bought until the new build has its own price.
    priceSeq += 1;
    price = { pending: true, stale: true };
    render();
    let result;
    try {
      result = await ask('select', { axis: axisKey, option: optionKey });
    } catch (error) {
      note = error.message;
      price = { failed: true };
      render();
      return;
    }
    if (result && result.applied === false) {
      note = result.refused || label.blocked;
    } else if (result && Array.isArray(result.moved) && result.moved.length) {
      const nameOf = (a, o) => {
        const axis = axes.find((item) => item.key === a);
        const option = axis && axis.options.find((item) => item.key === o);
        return [axis ? axis.label : a, option ? option.label : o];
      };
      note = label.moved + ' ' + result.moved.map((move) => nameOf(move.axis, move.from).join(': ') + ' → ' + nameOf(move.axis, move.to)[1]).join('; ');
    }
    refresh();
  }

  render();

  document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (target && target.closest('.ijv-retry')) {
      event.preventDefault();
      note = '';
      if (axes) {
        refreshPrice();
      } else {
        refresh();
      }
      return;
    }
    const choice = target && target.closest('.ijv-builder-box .ijv-tile');
    if (!choice) {
      return;
    }
    event.preventDefault();
    if (!axes) {
      pending = { axis: choice.dataset.axis, option: choice.dataset.option };
      return;
    }
    if (choice.classList.contains('is-off')) {
      note = choice.title;
      render();
      return;
    }
    pick(choice.dataset.axis, choice.dataset.option);
  });

  // The form's Add to cart and its submit, before the theme's own handlers see them (window, capture phase). A build
  // without its price, or with a required step not chosen, does not go to the cart. A build that can goes with the
  // form, as WooCommerce sends it: every field of the form, the shop's language, its notices and its redirect.
  function take(event) {
    const owner = form();
    const target = event.target instanceof Element ? event.target : null;
    const ours = event.type === 'submit' ? target === owner : !!(owner && target && owner.contains(target.closest('.single_add_to_cart_button')));
    if (!owner || !ours) {
      return;
    }
    event.stopImmediatePropagation();
    if (!buyable()) {
      event.preventDefault();
      askChoice();
    }
  }
  window.addEventListener('click', take, true);
  window.addEventListener('submit', take, true);
})();
