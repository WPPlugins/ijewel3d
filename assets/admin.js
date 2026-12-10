/*
 * iJewel 3D for WooCommerce: the admin screens.
 *
 * - Products › iJewel 3D: the shop manager signs in to iJewel here (signin.js, kept by this browser; the store's server
 *   keeps no sign-in). The sign-in adds this site's address to the account's domains (a dev domain: no slot), so the
 *   jeweller's price server answers the store. The configurators table and Match list the account's files from the
 *   Drive with that sign-in; the page's own PHP turns the rows into the table (ijewel_3d_items, ijewel_3d_configurators,
 *   ijewel_3d_match_table).
 * - The product screen's iJewel 3D tab: Choose a design (the signed-in account's folders and designs), the 3D preview,
 *   and the match table: each attribute value → a material of the design. The materials are read from the design's
 *   own file (its first bytes only). A value is matched from what was saved, else from what the store matched before
 *   for the same value, else by name. Everything goes into the product's form and is saved with Update.
 * - The product type "iJewel configurator" has a price like a simple product.
 */
(function () {
  'use strict';

  const cfg = window.ijewel3dAdmin || {};
  const match = window.Ijewel3dMatch;
  const L = cfg.labels || {};
  const post = (action, data) => {
    const body = new URLSearchParams(Object.assign({ action: action, _ajax_nonce: cfg.nonce }, data || {}));
    return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then((r) => r.json());
  };
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ---- The account ---------------------------------------------------------------------------------------

  const S = window.Ijewel3dSignin && cfg.api ? window.Ijewel3dSignin.session(cfg.site, cfg.instance, cfg.api) : null;

  /** A folder of the account, as the pages show it (the page's PHP maps the Drive's rows): {base, path, items}. */
  async function folderItems(path) {
    const listed = await S.list(path);
    const r = await post('ijewel_3d_items', { rows: JSON.stringify(listed.rows), base: listed.base });
    if (!r.success) {
      throw new Error((r.data && r.data.message) || '');
    }
    return { base: listed.base, path: listed.path, items: r.data.items };
  }

  /** This site's address in the account's domains: a dev domain (no slot), so the price server answers the store. */
  async function addSiteDomain() {
    const host = new URL(cfg.site).host;
    const res = await S.call('/api/drive/v1/domains/add', { method: 'POST', body: JSON.stringify({ origin: host, type: 'self-hosted', config: { tryon: false, dev: true } }) });
    // 409: the address is a domain already.
    if (!res.ok && res.status !== 409) {
      throw new Error('Could not add ' + host + ' to your iJewel domains (' + res.status + ').');
    }
  }

  const card = document.querySelector('[data-ijewel-account-card]');
  if (card && S) {
    const mine = S.account();
    if (mine) {
      card.innerHTML = '<p data-ijewel-account><span class="ijewel-badge ijewel-badge--ok">' + esc(L.signedIn) + '</span> <strong>' + esc(mine.email) + '</strong></p>'
        + '<p><button type="button" class="button" data-ijewel-signout>' + esc(L.signOut) + '</button> <a class="button button-link" href="' + esc(L.filesUrl) + '" target="_blank" rel="noopener">' + esc(L.openIjewel) + '</a></p>';
      card.querySelector('[data-ijewel-signout]').addEventListener('click', async () => {
        await S.signOut();
        window.location.reload();
      });
    } else {
      card.innerHTML = '<form class="ijewel-signin" data-ijewel-connect><p>' + esc(L.signInText) + '</p>'
        + '<p><label for="ijewel-email">' + esc(L.email) + '</label><br><input type="email" id="ijewel-email" class="regular-text" autocomplete="username" required></p>'
        + '<p><label for="ijewel-password">' + esc(L.password) + '</label><br><input type="password" id="ijewel-password" class="regular-text" autocomplete="current-password" required></p>'
        + '<p><button class="button button-primary">' + esc(L.signIn) + '</button> <a href="' + esc(L.forgotUrl) + '" target="_blank" rel="noopener">' + esc(L.forgot) + '</a> · '
        + '<a href="' + esc(L.signupUrl) + '" target="_blank" rel="noopener">' + esc(L.make) + '</a></p>'
        + '<p class="description">' + esc(L.google) + '</p><p class="ijewel-bad" data-ijewel-signin-error aria-live="polite"></p></form>';
      const form = card.querySelector('form');
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        const said = form.querySelector('[data-ijewel-signin-error]');
        button.disabled = true;
        said.textContent = '';
        try {
          await S.signIn(form.querySelector('#ijewel-email').value.trim(), form.querySelector('#ijewel-password').value);
          await addSiteDomain();
          window.location.reload();
        } catch (e) {
          said.textContent = e.message;
          button.disabled = false;
        }
      });
    }
  }

  // The configurators: the account's Configurators folder, listed here; the table from the page's PHP.
  const configurators = document.querySelector('[data-ijewel-configurators-body]');
  if (configurators && S) {
    (async () => {
      if (!S.account()) {
        configurators.innerHTML = '<p class="description">' + esc(L.needSignIn) + '</p>';
        return;
      }
      try {
        const top = await folderItems('');
        const home = top.items.find((item) => item.home);
        const listed = home ? await S.list(home.path) : { rows: [], base: top.base };
        const r = await post('ijewel_3d_configurators', { rows: JSON.stringify(listed.rows), base: top.base });
        if (!r.success) {
          throw new Error((r.data && r.data.message) || '');
        }
        configurators.innerHTML = r.data.html;
      } catch (e) {
        configurators.innerHTML = '<p class="ijewel-bad">' + esc(e.message) + '</p>';
      }
    })();
  }

  // Match 3D designs: the account's models, three folder levels deep (at most 20 folders); the table from the page's PHP.
  // Only the Match page's box: the product tab's match table is a [data-ijewel-match] too, inside the product's form.
  const matchBox = document.querySelector('.ijewel-admin [data-ijewel-match]');
  if (matchBox && S) {
    (async () => {
      if (!S.account()) {
        matchBox.innerHTML = '<div class="notice notice-error inline"><p>' + esc(L.needSignIn) + ' <a href="' + esc(cfg.page) + '">' + esc(L.signIn) + '</a></p></div>';
        return;
      }
      try {
        const designs = [];
        let queue = [(await folderItems('')).items];
        let listed = 1;
        for (let depth = 0; depth < 3 && queue.length && designs.length < 400; depth++) {
          const next = [];
          for (const items of queue) {
            for (const item of items) {
              if (item.kind === 'model') {
                designs.push({ id: item.id, name: item.name, public: item.public });
              } else if (item.kind === 'folder' && !item.home && listed < 20) {
                listed++;
                next.push((await folderItems(item.path).catch(() => ({ items: [] }))).items);
              }
            }
          }
          queue = next;
        }
        const r = await post('ijewel_3d_match_table', { ids: matchBox.getAttribute('data-ijewel-match'), designs: JSON.stringify(designs.slice(0, 400)) });
        if (!r.success) {
          throw new Error((r.data && r.data.message) || '');
        }
        matchBox.innerHTML = r.data.html;
      } catch (e) {
        matchBox.innerHTML = '<div class="notice notice-error inline"><p>' + esc(e.message) + '</p></div>';
      }
    })();
  }

  // The "Sign in to iJewel" notice: not while this browser is signed in (only the browser knows it).
  if (S && S.account()) {
    document.querySelectorAll('[data-ijewel-dismiss]').forEach((notice) => notice.remove());
  }

  // The "Sign in to iJewel" notice, dismissed for good.
  document.addEventListener('click', (event) => {
    const x = event.target instanceof Element ? event.target.closest('[data-ijewel-dismiss] .notice-dismiss') : null;
    if (x) {
      post('ijewel_3d_dismiss');
    }
  });

  // ---- The product type: priced like a simple product --------------------------------------------------------

  if (window.jQuery && document.getElementById('product-type')) {
    const $ = window.jQuery;
    $('.options_group.pricing, .general_options, ._tax_status_field').closest('.options_group').addClass('show_if_ijewel_configurator');
    $('.options_group.pricing').addClass('show_if_ijewel_configurator');
    $('#product-type').trigger('change');
  }

  // ---- The product's design ---------------------------------------------------------------------------------

  const panel = document.querySelector('[data-ijewel-design]');
  if (!panel || !match) {
    return;
  }
  const data = JSON.parse(panel.getAttribute('data-ijewel-design') || '{}');
  const field = (name) => document.querySelector('[data-ijewel-field="' + name + '"]');
  const $name = panel.querySelector('[data-ijewel-name]');
  const $remove = panel.querySelector('[data-ijewel-remove]');
  const $preview = panel.querySelector('[data-ijewel-preview]');
  const $match = panel.querySelector('[data-ijewel-match]');
  const $note = panel.querySelector('[data-ijewel-note]');
  const picker = document.querySelector('[data-ijewel-picker]');
  const saved = { link: field('design').value, matches: field('matches').value };
  const options = (data.options || []).filter((o) => o.values && o.values.length && !match.SIZE_LIKE.test(o.name));
  const learned = data.learned || {};
  let design = null;
  let variations = [];
  let seq = 0;

  const fileId = (link) => {
    const m = /\/files\/([A-Za-z0-9_-]{6,64})(?:\/|$)/.exec(String(link || '')) || /[?&]id=([A-Za-z0-9_-]{6,64})/.exec(String(link || ''));
    return m ? m[1] : '';
  };
  // Where the Drive serves files: the store's copy when it has one, else the store reads it (Ijewel_Account::files_base,
  // through ijewel_3d_items) once a design is read, not when the page opens.
  let filesBase = cfg.files ? Promise.resolve(cfg.files) : null;
  const filesOf = () => {
    filesBase = filesBase || post('ijewel_3d_items', { rows: '[]' }).then((r) => (r && r.success && r.data.files) || '').catch(() => '')
      .then((files) => {
        // Not read (a stale nonce, the Drive down): asked again at the next design, not kept empty for the page.
        if (!files) {
          filesBase = null;
        }
        return files;
      });
    return filesBase;
  };
  const workspaceOf = (link) => {
    const m = /^https:\/\/ijewel3d\.com\/([a-z0-9-]+)\/files\//.exec(String(link || ''));
    return m ? m[1] : 'drive';
  };
  const embed = (link, pairs) => {
    const id = fileId(link);
    const hash = (pairs || []).filter((p) => p[0] && p[1]).map((p) => encodeURIComponent(p[0]) + '=' + encodeURIComponent(p[1])).join('&');
    return cfg.embed + workspaceOf(link) + '/files/embedded?id=' + encodeURIComponent(id)
      + '&isAutoplay=true&isRemoveLoadingCover=true&isTitle=false&isShare=false&isConfigurator=false' + (hash ? '#?' + hash : '');
  };

  function note(text) {
    $note.textContent = text || '';
  }

  /** The design's record (name, model file) from the Drive's public file resolve, then its materials from the file. */
  async function read(link) {
    const n = ++seq;
    variations = [];
    $match.innerHTML = '<p class="description">' + esc(L.reading || 'Reading the design…') + '</p>';
    let record = null;
    try {
      record = await fetch(cfg.api + 'api/proxy/file-resolve?id=' + encodeURIComponent(fileId(link))).then((r) => r.json());
    } catch (error) {
      record = null;
    }
    if (n !== seq) {
      return;
    }
    if (!record || !record.found) {
      $name.innerHTML = '<strong>' + esc(fileId(link)) + '</strong>';
      $match.innerHTML = '';
      note(L.notShared || 'Shoppers cannot open this design: share it as "Anyone with the link" in iJewel.');
      return;
    }
    // As iJewel's embed page: the file where the Drive serves files, else the model the design's settings name.
    const files = await filesOf();
    if (n !== seq) {
      return;
    }
    const thumb = record.thumb && !/^thumb_/.test(record.thumb) && files ? files + record.thumb : '';
    $name.innerHTML = (thumb ? '<img src="' + esc(thumb) + '" alt="">' : '') + '<strong>' + esc(record.name || fileId(link)) + '</strong>';
    const model = record.file && files ? files + record.file : record.config && record.config.modelUrl;
    if (model) {
      try {
        const res = await fetch(model, { credentials: 'omit' });
        const gltf = res.ok ? await match.glbJson(res) : null;
        variations = gltf ? match.variationsOf(gltf) : [];
      } catch (error) {
        variations = [];
      }
    }
    if (n !== seq) {
      return;
    }
    drawMatch();
  }

  /** The table: each attribute value → a material of the design. */
  function drawMatch() {
    if (!design) {
      $match.innerHTML = '';
      return;
    }
    if (!options.length) {
      $match.innerHTML = data.options && data.options.length
        ? '' : '<p class="description">' + esc(L.noOptions || 'This product has no attributes for its variations: the 3D shows the design as it is. To follow a metal or a stone, add the attributes and variations, Update, then match them here.') + '</p>';
      writeMatches();
      return;
    }
    if (!variations.length) {
      $match.innerHTML = '<p class="description">' + esc(L.noVariations || 'This design has no material variations, so the 3D cannot follow the options. Add them in iJewel, or choose another design.') + '</p>';
      writeMatches();
      return;
    }
    const all = [];
    variations.forEach((v) => v.materials.forEach((m) => all.push({ variation: v.title, material: match.materialKey(m), name: m.name, uuid: m.uuid, color: m.color })));
    const indexOf = (va, ma) => all.findIndex((p) => p.variation === va && (p.material === ma || p.name === ma || p.uuid === ma));
    const keep = saved.link && fileId(saved.link) === fileId(design) ? match.parseLines(saved.matches) : new Map();
    const memory = match.parseLines(Object.keys(learned).map((k) => k + ' => ' + learned[k]).join('\n'));
    const rows = [];
    options.forEach((o) => {
      const v = match.pickVariation(variations, o);
      o.values.forEach((value) => {
        let i = -1;
        const key = String(value).trim().toLowerCase();
        for (const pair of keep.get(key) || []) {
          i = indexOf(pair[0], pair[1]);
          if (i >= 0) {
            break;
          }
        }
        // Not saved for this design: what the store matched before for this value, else a guess by name. A value
        // saved as "Not shown in 3D" stays so.
        if (i < 0 && !keep.size) {
          for (const pair of memory.get(key) || []) {
            i = indexOf(pair[0], pair[1]);
            if (i >= 0) {
              break;
            }
          }
          if (i < 0 && v) {
            const m = match.matchMaterial(v, value);
            if (m) {
              i = indexOf(v.title, match.materialKey(m));
            }
          }
        }
        if (/[&=]/.test(value)) {
          rows.push('<tr><td>' + esc(o.name) + '</td><td><b>' + esc(value) + '</b></td><td><span class="description">' + esc(L.unsafe || 'The 3D cannot follow a value with & or =. Rename it.') + '</span></td></tr>');
          return;
        }
        const groups = variations.map((vv) => '<optgroup label="' + esc(vv.title) + '">' + all.map((p, n) => (p.variation === vv.title && !/[&=]/.test(p.variation + p.material)
          ? '<option value="' + n + '"' + (n === i ? ' selected' : '') + '>' + esc(p.material) + '</option>' : '')).join('') + '</optgroup>').join('');
        rows.push('<tr><td>' + esc(o.name) + '</td><td><b>' + esc(value) + '</b></td><td><select data-ijewel-value="' + esc(value) + '" class="' + (i < 0 ? 'ijewel-pick' : '') + '"><option value="">'
          + esc(L.notShown || 'Not shown in 3D') + '</option>' + groups + '</select></td></tr>');
      });
    });
    $match.innerHTML = '<table class="widefat ijewel-match-table"><thead><tr><th>' + esc(L.option || 'Attribute') + '</th><th>' + esc(L.value || 'Value') + '</th><th>' + esc(L.material || 'Material in the 3D') + '</th></tr></thead><tbody>' + rows.join('') + '</tbody></table>';
    $match._all = all;
    writeMatches();
    // The preview opens on the first matched value's material.
    const first = Array.prototype.find.call($match.querySelectorAll('select'), (s) => s.value);
    if (first) {
      showMaterial(all[+first.value]);
    }
  }

  function writeMatches() {
    const all = $match._all || [];
    const lines = Array.prototype.filter.call($match.querySelectorAll('select[data-ijewel-value]'), (s) => s.value)
      .map((s) => ({ value: s.getAttribute('data-ijewel-value'), variation: all[+s.value].variation, material: all[+s.value].material }));
    field('matches').value = design ? match.toLines(lines) : '';
    status();
  }

  function showMaterial(p) {
    if (!p || !design || $preview.hidden) {
      return;
    }
    try {
      $preview.contentWindow.location.replace(embed(design, [[p.variation, p.material]]));
    } catch (error) {
      $preview.src = embed(design, [[p.variation, p.material]]);
    }
  }

  $match.addEventListener('change', (event) => {
    const select = event.target.closest('select[data-ijewel-value]');
    if (!select) {
      return;
    }
    select.className = select.value ? '' : 'ijewel-pick';
    writeMatches();
    showMaterial(($match._all || [])[+select.value]);
  });

  function status() {
    const changed = field('design').value !== saved.link || field('matches').value !== saved.matches;
    $remove.hidden = !design;
    note(!design ? (L.pick || 'Choose a design from your iJewel account.') : changed ? (L.unsaved || 'Not on your store until you Update the product.') : (L.saved || 'On your store: shoppers see the 3D on this product.'));
  }

  function setDesign(link) {
    seq += 1; // A read still under way is for the design before.
    design = link || null;
    field('design').value = link || '';
    if (!link) {
      $preview.hidden = true;
      $preview.removeAttribute('src');
      $name.textContent = '';
      $match.innerHTML = '';
      field('matches').value = '';
      status();
      return;
    }
    $preview.hidden = false;
    $preview.src = embed(link);
    status();
    read(link);
  }

  $remove.addEventListener('click', () => setDesign(''));

  // ---- The picker -------------------------------------------------------------------------------------------

  let crumbs = [];
  async function folder(path, name) {
    const items = picker.querySelector('[data-ijewel-items]');
    items.innerHTML = '<p class="description">…</p>';
    let r;
    try {
      if (!S || !S.account()) {
        throw new Error(L.needSignIn);
      }
      const listed = await folderItems(path);
      // The picker: the account's folders and models; not the Configurators folder.
      r = { data: { items: listed.items.filter((item) => (item.kind === 'folder' && !item.home) || item.kind === 'model') } };
    } catch (e) {
      items.innerHTML = '<p class="ijewel-bad">' + esc(e.message) + '</p>';
      return;
    }
    if (!path) {
      crumbs = [{ name: L.drive || 'Your iJewel Drive', path: '' }];
    } else if (crumbs[crumbs.length - 1].path !== path) {
      crumbs.push({ name: name, path: path });
    }
    picker.querySelector('[data-ijewel-crumbs]').innerHTML = crumbs.map((c, i) => (i === crumbs.length - 1 ? '<b>' + esc(c.name) + '</b>'
      : '<button type="button" class="button-link" data-crumb="' + i + '">' + esc(c.name) + '</button> / ')).join('');
    items.innerHTML = r.data.items.map((item) => '<button type="button" class="ijewel-picker__item' + (item.kind === 'model' && !item.public ? ' is-private' : '') + '" data-item="' + esc(JSON.stringify(item)) + '">'
      + (item.thumb ? '<img src="' + esc(item.thumb) + '" alt="" loading="lazy">' : '<span class="ijewel-picker__ph">' + (item.kind === 'folder' ? esc(L.folder || 'Folder') : '3D') + '</span>')
      + '<span class="ijewel-picker__name">' + esc(item.name) + '</span><span class="description">' + (item.kind === 'folder' ? esc(L.open || 'Open') : item.public ? '' : esc(L.private || 'Not shared yet')) + '</span></button>').join('')
      || '<p class="description">' + esc(L.empty || 'No 3D file in this folder.') + '</p>';
  }

  panel.querySelector('[data-ijewel-choose]').addEventListener('click', () => {
    picker.showModal();
    folder('', '');
  });
  picker.addEventListener('click', (event) => {
    // The dialog sits inside the product's form (a form of its own would be dropped): its close button is a plain button.
    if (event.target.closest('[data-ijewel-close]')) {
      picker.close();
      return;
    }
    const crumb = event.target.closest('[data-crumb]');
    if (crumb) {
      crumbs = crumbs.slice(0, +crumb.dataset.crumb + 1);
      const c = crumbs.pop();
      folder(c.path, c.name);
      return;
    }
    const button = event.target.closest('[data-item]');
    if (!button) {
      return;
    }
    const item = JSON.parse(button.getAttribute('data-item'));
    if (item.kind === 'folder') {
      folder(item.path, item.name);
      return;
    }
    if (!item.public) {
      window.alert(L.notPublic || 'Shoppers cannot open this design: share it as "Anyone with the link" in iJewel, then choose it again.');
      return;
    }
    picker.close();
    setDesign(item.link);
  });

  if (saved.link) {
    setDesign(saved.link);
  } else {
    status();
  }
})();
