/*
 * iJewel 3D for WooCommerce: the shop manager's own iJewel sign-in on the admin pages (IJ-1282).
 *
 * The Drive's password login without its cookie mode answers a token and a refresh token (as BatchX signs in); this
 * page keeps them in this browser's storage for this site and renews the token itself (/auth/refresh-token, named by
 * the old token). The store's server never gets them. The session shows in the account's sessions on iJewel, and
 * signing it out there ends it here. The account's files are read with the token from the Drive's own files/select.
 */
(function () {
  'use strict';

  const FIELDS = 'id,updated,path,name,thumb,file,meta,tags';

  /** A token's claims, read without checking (the Drive checks it on every call). */
  const claims = (token) => {
    try {
      const part = String(token).split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
      return JSON.parse(atob(part + '='.repeat((4 - part.length % 4) % 4))) || {};
    } catch (error) {
      return {};
    }
  };

  /** An error the pages show as "sign in". */
  const signedOut = (message) => Object.assign(new Error(message || 'Sign in to your iJewel account first.'), { signin: true });

  /**
   * The sign-in of this site on one Drive instance. `api`: the Drive's API (https://<instance>.app.ijewel3d.com/).
   */
  function session(site, instance, api) {
    const host = String(api).replace(/\/+$/, '');
    const key = 'ijewel-signin:' + instance + ':' + site;
    let refreshing = null;

    const read = () => {
      try {
        return JSON.parse(window.localStorage.getItem(key) || 'null');
      } catch (error) {
        return null;
      }
    };
    const write = (s) => {
      try {
        if (s) {
          window.localStorage.setItem(key, JSON.stringify(s));
        } else {
          window.localStorage.removeItem(key);
        }
      } catch (error) {
        // Storage refused (a private window): the next page asks to sign in again.
      }
    };
    const post = async (path, body, token) => {
      const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
      if (token) {
        headers.Authorization = 'Bearer ' + token;
      }
      const res = await fetch(host + '/api/raw/v1' + path, { method: 'POST', headers: headers, body: JSON.stringify(body) });
      return { res: res, out: await res.json().catch(() => ({})) };
    };

    /** Signs in with the account's email and password; the account {id, email, base}. */
    async function signIn(email, password) {
      const r = await post('/users/auth/login-password', { email: email, password: password });
      if (!r.res.ok || !r.out.token || !r.out.refresh_token) {
        throw new Error(r.res.status === 400 ? 'Wrong email or password.' : (r.out.message || r.out.error || 'Sign-in failed (' + r.res.status + ').'));
      }
      let meta = {};
      try {
        meta = typeof (r.out.record || {}).meta === 'string' ? JSON.parse(r.out.record.meta) : ((r.out.record || {}).meta || {});
      } catch (error) {
        meta = {};
      }
      const account = { id: String((r.out.record || {}).id || claims(r.out.token).id || ''), email: String((r.out.record || {}).email || email),
        base: meta && typeof meta.base === 'string' && meta.base ? meta.base : null };
      write({ token: r.out.token, refresh: r.out.refresh_token, account: account });
      return account;
    }

    /** The signed-in account, or null. */
    const account = () => (read() || {}).account || null;

    /** A live token: renewed a minute before it ends (or now, with `renew`); one renewal at a time. */
    async function token(renew) {
      const s = read();
      if (!s || !s.token || !s.refresh) {
        throw signedOut();
      }
      if (!renew && (claims(s.token).exp || 0) * 1000 > Date.now() + 60000) {
        return s.token;
      }
      if (!refreshing) {
        refreshing = (async () => {
          const r = await post('/users/auth/refresh-token', { refresh_token: s.refresh }, s.token);
          if (r.res.ok && r.out.token) {
            write(Object.assign({}, s, { token: r.out.token, refresh: r.out.refresh_token || s.refresh }));
            return r.out.token;
          }
          const now = read();
          if (now && now.token && now.token !== s.token && (claims(now.token).exp || 0) * 1000 > Date.now() + 60000) {
            return now.token;
          }
          if (r.res.status === 401 || r.res.status === 403) {
            write(null);
            throw signedOut('Your iJewel sign-in has ended. Sign in again.');
          }
          throw new Error(r.out.message || r.out.error || 'Could not renew the iJewel sign-in (' + r.res.status + ').');
        })().finally(() => {
          refreshing = null;
        });
      }
      return refreshing;
    }

    /** Ends the session on iJewel too (best effort) and forgets it here. */
    async function signOut() {
      const s = read();
      write(null);
      if (s && s.token && s.refresh) {
        await post('/users/auth/logout', { refresh_token: s.refresh }, s.token).catch(() => null);
      }
    }

    /** A call to the Drive as the account (`path` from the host); renewed once on a 401. */
    async function call(path, init) {
      const opts = init || {};
      const send = async (t) => fetch(host + path, Object.assign({}, opts, { headers: Object.assign({ Accept: 'application/json' },
        opts.body ? { 'Content-Type': 'application/json' } : {}, opts.headers || {}, { Authorization: 'Bearer ' + t }) }));
      const res = await send(await token());
      return res.status === 401 ? send(await token(true)) : res;
    }

    /** One folder of the account (its top level when `path` is empty): {base, path, rows}, as the Drive gives it. */
    async function list(path) {
      const a = account();
      if (!a) {
        throw signedOut();
      }
      const base = a.base || '/';
      const at = path || base;
      const q = new URLSearchParams({ where: 'path=' + JSON.stringify(at) + ' & deleted_by=null', select: FIELDS, limit: '1000', offset: '0' });
      const res = await call('/api/raw/v1/files/select?' + q.toString());
      if (!res.ok) {
        throw new Error('Could not list your iJewel files (' + res.status + ').');
      }
      const rows = await res.json();
      return { base: base, path: at, rows: Array.isArray(rows) ? rows : [] };
    }

    return { signIn: signIn, account: account, token: token, signOut: signOut, call: call, list: list };
  }

  window.Ijewel3dSignin = { session: session };
})();
