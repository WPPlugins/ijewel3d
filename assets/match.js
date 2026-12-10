/*
 * iJewel 3D for WooCommerce: matching a product's attribute values to a design's materials (the iJewel Drive's
 * src/shopify/match.js), and reading a design's materials from its file. Plain functions: admin.js uses them, and the
 * unit tests run against this exact file in Node.
 *
 * A variation is {title, uuid, materials: [{name, label, uuid, color}]}; the 3D matches the variation by title or uuid
 * and the material by label, name or uuid.
 */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) {
    module.exports = api;
  } else {
    root.Ijewel3dMatch = api;
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** Lower case, letters and digits only, single spaces: "Yellow Gold" and "yellow-gold" are the same. */
  function normalize(s) {
    return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
  }

  /** How well two names match: 3 the same, 2 one contains the other, 1 a word in common, 0 nothing. */
  function score(a, b) {
    const x = normalize(a);
    const y = normalize(b);
    if (!x || !y) {
      return 0;
    }
    if (x === y) {
      return 3;
    }
    if (x.includes(y) || y.includes(x)) {
      return 2;
    }
    const words = new Set(x.split(' '));
    return y.split(' ').some((w) => w.length > 2 && words.has(w)) ? 1 : 0;
  }

  /** The name the 3D link writes for a material: its label when it has one, else its name. */
  const materialKey = (m) => m.label || m.name || m.uuid || '';

  /** The material of a variation that best matches a value, or null. */
  function matchMaterial(variation, value) {
    let best = null;
    let bestScore = 0;
    for (const m of variation.materials || []) {
      const s = Math.max(score(materialKey(m), value), score(m.name, value));
      if (s > bestScore) {
        best = m;
        bestScore = s;
      }
    }
    return best;
  }

  /** The variation an attribute most likely drives: the one whose materials match the most values, then by name. */
  function pickVariation(variations, option) {
    let best = null;
    let bestScore = 0;
    for (const v of variations || []) {
      let s = 0;
      for (const value of option.values || []) {
        if (matchMaterial(v, value)) {
          s += 2;
        }
      }
      s += score(v.title, option.name) > 0 ? 1 : 0;
      if (s > bestScore) {
        best = v;
        bestScore = s;
      }
    }
    return best;
  }

  /** Match lines, parsed: Map<lower-case value, [[variation, material], …]>. */
  function parseLines(text) {
    const out = new Map();
    for (const raw of String(text || '').split(/\r\n|\r|\n/)) {
      const line = raw.trim();
      if (!line || line.charAt(0) === '#') {
        continue;
      }
      const arrow = line.indexOf('=>');
      if (arrow < 0) {
        continue;
      }
      const value = line.slice(0, arrow).trim().toLowerCase();
      const pairs = line.slice(arrow + 2).split('&').map((p) => {
        const i = p.indexOf('=');
        return i < 0 ? null : [p.slice(0, i).trim(), p.slice(i + 1).trim()];
      }).filter((p) => p && p[0] && p[1]);
      if (value && pairs.length) {
        out.set(value, pairs);
      }
    }
    return out;
  }

  /** Match lines from the matches [{value, variation, material}]: one line per value. */
  function toLines(matches) {
    const lines = [];
    for (const m of matches) {
      if (!m.value || !m.variation || !m.material || /[&=]/.test(m.value + m.variation + m.material)) {
        continue;
      }
      lines.push(m.value + ' => ' + m.variation + '=' + m.material);
    }
    return lines.join('\n');
  }

  // Options that never change the 3D: a size, a length, a width, an engraving.
  const SIZE_LIKE = /size|length|width|engrav|gr(ö|oe)(ss|ß)e|l(ä|ae)nge|taille|talla|misura|longueur|largeur/i;

  /**
   * The design's material variations from its file's JSON (a GLB's first chunk): the WEBGI_viewer extension's
   * MaterialConfiguratorPlugin, its materials named from the extension's resources.
   * @param {object} gltf The glTF JSON.
   * @returns {Array<{title, uuid, materials: Array<{name, label, uuid, color}>}>}
   */
  function variationsOf(gltf) {
    const out = [];
    for (const scene of (gltf && gltf.scenes) || []) {
      const viewer = scene && scene.extensions && scene.extensions.WEBGI_viewer;
      if (!viewer) {
        continue;
      }
      const resources = (viewer.resources && viewer.resources.materials) || {};
      for (const plugin of viewer.plugins || []) {
        if (!plugin || !Array.isArray(plugin.variations) || !/MaterialConfigurator/.test(String(plugin.type || ''))) {
          continue;
        }
        for (const v of plugin.variations) {
          const materials = (v.materials || []).map((ref) => {
            const m = (ref && resources[ref.uuid]) || {};
            const color = typeof m.color === 'number' ? '#' + ('000000' + m.color.toString(16)).slice(-6) : '';
            return { name: m.name || '', label: (m.userData && m.userData.label) || '', uuid: ref && ref.uuid, color: color };
          }).filter((m) => m.name || m.label);
          if (materials.length) {
            out.push({ title: v.title || v.uuid, uuid: v.uuid, materials: materials });
          }
        }
      }
    }
    return out;
  }

  /**
   * The JSON chunk of a GLB, read from the start of the file only (the meshes and textures after it are never
   * downloaded). Null when the file is not a GLB.
   * @param {Response} response A fetch() response of the file.
   */
  async function glbJson(response) {
    const reader = response.body.getReader();
    let bytes = new Uint8Array(0);
    let need = 20;
    while (bytes.length < need) {
      const part = await reader.read();
      if (part.done) {
        break;
      }
      const joined = new Uint8Array(bytes.length + part.value.length);
      joined.set(bytes);
      joined.set(part.value, bytes.length);
      bytes = joined;
      if (bytes.length >= 20 && need === 20) {
        const view = new DataView(bytes.buffer);
        if (view.getUint32(0, true) !== 0x46546c67) {
          reader.cancel();
          return null;
        }
        need = 20 + view.getUint32(12, true);
      }
    }
    reader.cancel().catch(() => {});
    if (bytes.length < need) {
      return null;
    }
    return JSON.parse(new TextDecoder().decode(bytes.subarray(20, need)));
  }

  return { normalize, score, materialKey, matchMaterial, pickVariation, parseLines, toLines, SIZE_LIKE, variationsOf, glbJson };
});
