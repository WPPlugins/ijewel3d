/*
 * iJewel 3D for WooCommerce: the rules without the page (the iJewel Shopify app's ijewel-viewer-core.js, for
 * WooCommerce's attributes).
 *
 * Turns a product's design (an iJewel Drive share link), its matches (one line per attribute value:
 * "Yellow Gold => Metal=Gold") and the shopper's choice into the iframe URL of the Drive's own embed page,
 * /<workspace>/files/embedded?id=<id>. The materials go after "#?": the embed's viewer applies them again on
 * "hashchange", without a restart. A change of metal then switches the metal in the open 3D view.
 * No DOM access here, so the unit tests run in Node against this exact file.
 */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = api;
  } else {
    root.Ijewel3dCore = api;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  const ORIGIN = 'https://ijewel3d.com';
  // The embed page shows its own parts unless a parameter says "false": on a shop's page never its title and share
  // button; its side bar of buttons unless the store switches it off; its material panel only when asked.
  const ALWAYS_OFF = 'isShare=false&isTitle=false';
  const BUTTONS_OFF = 'isQuality=false&isResetView=false&isRotateCamera=false&isFitObject=false&isFullScreen=false'
    + '&isEnabledZoom=false&isPlayCameraViews=false&isPlayAnimations=false';
  const PANEL_OFF = 'isConfigurator=false';
  const START = 'isAutoplay=true&isRemoveLoadingCover=true';
  const FILE_ID = /^[A-Za-z0-9_-]{6,64}$/;
  const WORKSPACE = /^[a-z0-9][a-z0-9-]{0,40}$/;
  // The viewer decodes its whole parameter string once before it splits it.
  const FORBIDDEN = /[&=%+]/;
  // The words of the 3D's large Try-On button, by the embed page's parameter (settings.tryOnLabels).
  const TRYON_LABELS = ['tryOnLabel', 'tryOnStartingLabel', 'tryOnStopLabel'];

  /** The design behind a link: {workspace, id}, or null (a Drive share link, an embed link or a bare file id). */
  function designOf(link) {
    const value = String(link || '').trim();
    if (FILE_ID.test(value)) {
      return { workspace: 'drive', id: value };
    }
    let url;
    try {
      url = new URL(value);
    } catch (error) {
      return null;
    }
    if (url.protocol !== 'https:' || url.hostname !== 'ijewel3d.com') {
      return null;
    }
    const parts = url.pathname.split('/').filter(Boolean);
    if (parts.length < 3 || parts[1] !== 'files' || !WORKSPACE.test(parts[0])) {
      return null;
    }
    const id = parts[2] === 'embedded' ? url.searchParams.get('id') : parts[2];
    return id && FILE_ID.test(id) ? { workspace: parts[0], id: id } : null;
  }

  /**
   * The embed page of a design, without materials. `panel`: the material panel shows. `settings.tryOnButton`: the large
   * "Try it on your hand" button over the 3D (a design with Try-On); `settings.tryOnLabels`: its words.
   */
  function embedUrl(link, settings, panel) {
    const design = designOf(link);
    if (!design) {
      return null;
    }
    const off = [ALWAYS_OFF];
    if (settings && settings.buttons === false) {
      off.push(BUTTONS_OFF);
    }
    if (!panel) {
      off.push(PANEL_OFF);
    }
    if (settings && settings.tryOnButton === true) {
      off.push('isTryOnButton=true');
    }
    const labels = (settings && settings.tryOnLabels) || {};
    TRYON_LABELS.forEach((key) => {
      if (typeof labels[key] === 'string' && labels[key] !== '') {
        off.push(key + '=' + encodeURIComponent(labels[key]));
      }
    });
    return ORIGIN + '/' + design.workspace + '/files/embedded?id=' + encodeURIComponent(design.id) + '&' + START + '&' + off.join('&');
  }

  /**
   * Reads the match lines, one per attribute value: "Yellow Gold => Metal=Gold", several pairs joined with "&".
   * Left: the value, case-insensitive. Lines the viewer could not read back are skipped.
   * @returns {Map<string, Array<[string, string]>>} viewer pairs by lower-case value
   */
  function parseMapping(text) {
    const mapping = new Map();
    String(text || '').split(/\r\n|\r|\n/).forEach((rawLine) => {
      const line = rawLine.trim();
      if (line === '' || line.charAt(0) === '#') {
        return;
      }
      const arrow = line.indexOf('=>');
      if (arrow < 0) {
        return;
      }
      const value = line.slice(0, arrow).trim().toLowerCase();
      const pairs = [];
      line.slice(arrow + 2).split('&').forEach((assignment) => {
        const equals = assignment.indexOf('=');
        const key = (equals < 0 ? assignment : assignment.slice(0, equals)).trim();
        const material = equals < 0 ? '' : assignment.slice(equals + 1).trim();
        if (key !== '' && material !== '' && !FORBIDDEN.test(key + material)) {
          pairs.push([key, material]);
        }
      });
      if (value !== '' && pairs.length > 0) {
        mapping.set(value, pairs);
      }
    });
    return mapping;
  }

  /** The viewer pairs of the chosen values; a later value wins for the same variation. */
  function mappedPairs(values, text) {
    const mapping = parseMapping(text);
    const pairs = new Map();
    (values || []).forEach((name) => {
      (mapping.get(String(name).trim().toLowerCase()) || []).forEach((pair) => {
        pairs.delete(pair[0]);
        pairs.set(pair[0], pair[1]);
      });
    });
    return Array.from(pairs.entries());
  }

  /**
   * The value the jeweller matched to a material of the 3D: what the shop's option selects when the shopper picks that
   * material in the 3D's panel. `variation` and `material` are every name the viewer knows them by. Null for none.
   */
  function valueFor(text, variation, material) {
    const names = (list) => [].concat(list || []).map((name) => String(name).trim().toLowerCase());
    const variations = names(variation);
    const materials = names(material);
    for (const [value, pairs] of parseMapping(text)) {
      if (pairs.some((pair) => variations.includes(pair[0].toLowerCase()) && materials.includes(pair[1].toLowerCase()))) {
        return value;
      }
    }
    return null;
  }

  function toQuery(pairs) {
    return (pairs || [])
      .filter((pair) => pair[0] && pair[1] && !FORBIDDEN.test(pair[0] + pair[1]))
      .map((pair) => encodeURIComponent(pair[0]) + '=' + encodeURIComponent(pair[1]))
      .join('&');
  }

  /** The iframe URL for a design and the chosen values: the embed page, then "#?" with the materials. */
  function viewerSrc(link, values, mapping, settings, panel) {
    const url = embedUrl(link, settings, panel);
    if (!url) {
      return null;
    }
    const query = toQuery(mappedPairs(values, mapping));
    return url + (query !== '' ? '#?' + query : '');
  }

  /**
   * What the open iframe must do to show `next`: "none"; "hash" (only the materials change: replacing the fragment
   * switches them without a reload); "reload" (another design, or a variation lost its value: only a new load brings
   * back the file's own material).
   */
  function navigation(current, next) {
    if (current === next) {
      return 'none';
    }
    if (!current || !next) {
      return 'reload';
    }
    const a = current.split('#');
    const b = next.split('#');
    if (a[0] !== b[0]) {
      return 'reload';
    }
    const keys = (fragment) => (fragment || '').replace(/^\?/, '').split('&').filter(Boolean).map((pair) => pair.split('=')[0]);
    const nextKeys = keys(b[1]);
    return keys(a[1]).some((key) => nextKeys.indexOf(key) < 0) ? 'reload' : 'hash';
  }

  /**
   * The values the shopper chose, as the match lines name them: WooCommerce's fields carry a global attribute's term
   * slug ("yellow-gold"); the page config maps it to its name ("Yellow Gold").
   * @param {object} config {attributes: {field: {slug: name}}}
   * @param {Array<[string, string]>} fields [[field name, value]]
   */
  function chosenValues(config, fields) {
    const attributes = (config && config.attributes) || {};
    const out = [];
    (fields || []).forEach((field) => {
      const value = String(field[1] || '');
      if (value === '') {
        return;
      }
      const terms = attributes[field[0]] || {};
      out.push(Object.prototype.hasOwnProperty.call(terms, value) ? String(terms[value]) : value);
    });
    return out;
  }

  /** The iframe URL for the shopper's choice, or null when the product has no design. */
  function srcForChoice(config, fields) {
    const settings = (config && config.settings) || {};
    return viewerSrc(config && config.link, chosenValues(config, fields), config && config.mapping, settings, !!settings.materialPanel);
  }

  return { ORIGIN, designOf, embedUrl, parseMapping, mappedPairs, valueFor, toQuery, viewerSrc, navigation, chosenValues, srcForChoice };
});
