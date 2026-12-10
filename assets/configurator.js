/*
 * iJewel 3D for WooCommerce: a configurator product shown as the iJewel configurator itself (setting "Look on your
 * store": iJewel configurator), as the iJewel Shopify app's ijewel-configurator.js. The configurator the jeweller made
 * and previewed in iJewel, whole: the 3D, the choices, the price and Add to cart, in the gallery's place at the full
 * width of the product; the theme's price and Add to cart give way (the product's title and text stay below).
 *
 * Its Add to cart (the embed's `cart:requested` event, postMessage protocol 2) adds the build through WooCommerce's
 * Store API (POST /wc/store/v1/cart/add-item with ijewel_state): the server checks the build and prices it with iJewel,
 * then the shopper goes to the cart.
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
  if (!config.configurator || config.look !== 'configurator') {
    return;
  }
  window.ijewel3dBuilderMounted = true;
  document.documentElement.classList.add('ijv-whole-page');
  const data = configElement.dataset;
  const label = {
    adding: data.labelAdding || 'Adding to your cart…',
    failed: data.labelFailed || 'This item could not be added to the cart. Please try again.',
    noView: data.labelUnavailable || 'This item cannot be ordered online right now. Please contact us.',
  };
  let nonce = config.storeApiNonce || '';
  let busy = false;

  function frame() {
    const element = document.querySelector('.ijv-config-stage iframe');
    return element ? element.contentWindow : null;
  }

  function status(text, tone, still) {
    const line = document.querySelector('.ijv-whole__status');
    if (line) {
      line.textContent = text || '';
      line.setAttribute('data-tone', tone || '');
      if (text && tone === 'error' && !still) {
        line.scrollIntoView({ block: 'center', behavior: 'smooth' });
      }
    }
  }

  // The configurator runs in the 3D stage. Without it after 5 seconds (a theme or another plugin printed its own product
  // gallery; a stage that shows a moment late still counts), it cannot show: say so to the shopper, without moving the
  // page, and in the console.
  let noView = false;
  window.setTimeout(() => {
    if (!document.querySelector('.ijv-config-stage iframe')) {
      noView = true;
      console.warn('iJewel 3D: this configurator product has no 3D stage (.ijv-config-stage iframe), so the configurator cannot show. The theme or another plugin printed its own product gallery in place of the plugin\'s (WooCommerce template single-product/product-image.php).');
      status(label.noView, 'error', true);
    }
  }, 5000);

  let nextId = 0;
  const asks = new Map();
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
          reject(new Error('no answer'));
        }
      }, 15000);
    });
  }

  async function addToCart(given) {
    if (busy) {
      return;
    }
    busy = true;
    status(label.adding, '');
    let state = given && typeof given.state === 'string' ? given.state : '';
    if (!state) {
      state = await ask('getState').catch(() => '');
    }
    const post = () => fetch(config.addUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Nonce: nonce },
      body: JSON.stringify({ id: config.product, quantity: 1, ijewel_state: state }),
    });
    let res = null;
    let answer = null;
    try {
      res = await post();
      if (res.headers.get('Nonce')) {
        nonce = res.headers.get('Nonce');
      }
      // A page served from a cache carries an old nonce: the answer brings a fresh one.
      if (res.status === 401 || res.status === 403) {
        res = await post();
      }
      answer = await res.json().catch(() => null);
    } catch (error) {
      answer = null;
    }
    busy = false;
    if (res && res.ok) {
      status('', '');
      window.location.assign(config.cartUrl);
      return;
    }
    status((answer && answer.message) || label.failed, 'error');
  }

  window.addEventListener('message', (event) => {
    const message = event.data;
    if (event.origin !== core.ORIGIN || !message || message.source !== 'ijewel' || message.v !== 2 || event.source !== frame()) {
      return;
    }
    // A stage that showed after the 5-second check: it answers, so the configurator shows after all.
    if (noView) {
      noView = false;
      status('');
    }
    if (message.event === 'cart:requested') {
      addToCart(message.data);
      return;
    }
    const waiting = asks.get(message.id);
    if (waiting) {
      asks.delete(message.id);
      if (message.error) {
        waiting.reject(new Error(message.error.message || 'error'));
      } else {
        waiting.resolve(message.result);
      }
    }
  });
})();
