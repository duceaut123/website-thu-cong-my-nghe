// MySQL compatibility bridge for pages migrated from Firebase Realtime Database.
// Authentication is stored in a PHP session; never treat localStorage as proof of login.
(function () {
  'use strict';
  const API = 'api.php';
  const PRELOAD = window.__TC_PRELOADED || null;
  const initialData = PRELOAD && PRELOAD.data || {};
  const listeners = new Set();
  let sessionLoaded = false;

  async function request(url, options = {}) {
    const response = await fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store',
      ...options,
      headers: { 'Content-Type': 'application/json', ...(options.headers || {}) }
    });
    let result = {};
    try { result = await response.json(); } catch (_) {}
    if (!response.ok) {
      const error = new Error(result.error || 'Yêu cầu không thành công.');
      error.status = response.status;
      throw error;
    }
    return result;
  }

  async function call(path = '', method = 'GET', data) {
    const url = API + '?action=data&path=' + encodeURIComponent(path);
    return request(url, {
      method,
      body: method === 'GET' ? undefined : JSON.stringify({ data: data ?? {} })
    });
  }

  function notify(user) {
    listeners.forEach(fn => {
      try { fn(user); } catch (error) { console.error('Auth listener:', error); }
    });
  }

  const authObj = {
    currentUser: null,
    _sessionPromise: null,
    _loadSession() {
      if (!this._sessionPromise) {
        this._sessionPromise = (PRELOAD ? Promise.resolve({user: PRELOAD.user || null}) : request(API + '?action=me'))
          .then(result => {
            this.currentUser = result.user || null;
            sessionLoaded = true;
            return this.currentUser;
          })
          .catch(error => {
            console.error('Không kiểm tra được phiên đăng nhập:', error);
            this.currentUser = null;
            sessionLoaded = true;
            return null;
          });
      }
      return this._sessionPromise;
    },
    onAuthStateChanged(callback) {
      listeners.add(callback);
      this._loadSession().then(user => {
        if (listeners.has(callback)) callback(user);
      });
      return () => listeners.delete(callback);
    },
    async signInWithEmailAndPassword(email, password) {
      const result = await request(API + '?action=login', {
        method: 'POST',
        body: JSON.stringify({ email, password })
      });
      this.currentUser = result.user || null;
      this._sessionPromise = Promise.resolve(this.currentUser);
      sessionLoaded = true;
      notify(this.currentUser);
      return { user: this.currentUser };
    },
    async createUserWithEmailAndPassword(email, password) {
      const result = await request(API + '?action=register', {
        method: 'POST',
        body: JSON.stringify({ email, password, name: String(email).split('@')[0] })
      });
      return { user: result.user };
    },
    async signOut() {
      await request(API + '?action=logout', { method: 'POST', body: '{}' });
      this.currentUser = null;
      this._sessionPromise = Promise.resolve(null);
      sessionLoaded = true;
      try {
        localStorage.removeItem('user');
        localStorage.removeItem('userRole');
        localStorage.removeItem('role');
      } catch (_) {}
      notify(null);
    }
  };

  function snap(value, key) {
    return {
      key,
      val: () => value,
      exists: () => value !== null && value !== undefined,
      forEach(callback) {
        if (value && typeof value === 'object') {
          for (const [childKey, childValue] of Object.entries(value)) {
            if (callback(snap(childValue, childKey)) === true) break;
          }
        }
      },
      numChildren: () => value && typeof value === 'object' ? Object.keys(value).length : 0
    };
  }

  class Ref {
    constructor(path = '', query = {}) {
      this.path = path.replace(/^\/+|\/+$/g, '');
      this.q = query;
      this.key = this.path.split('/').pop() || null;
    }
    child(key) { return new Ref(this.path + '/' + key, this.q); }
    orderByChild(key) { return new Ref(this.path, { ...this.q, sort: key }); }
    equalTo(value) { return new Ref(this.path, { ...this.q, equals: value }); }
    limitToLast(count) { return new Ref(this.path, { ...this.q, last: count }); }
    async once(event, callback) {
      const segments = this.path.split('/').filter(Boolean);
      const source = initialData[segments[0]];
      let value;
      if (source !== undefined) {
        value = source;
        for (const segment of segments.slice(1)) value = value?.[segment];
        value = value ?? null;
      } else {
        value = (await call(this.path)).data ?? null;
      }
      if (value && typeof value === 'object' && !Array.isArray(value) && (this.q.sort || this.q.last)) {
        let entries = Object.entries(value);
        if (this.q.sort) entries = entries.filter(([, item]) =>
          !Object.prototype.hasOwnProperty.call(this.q, 'equals') || item?.[this.q.sort] == this.q.equals
        );
        if (this.q.last) entries = entries.slice(-this.q.last);
        value = Object.fromEntries(entries);
      }
      const snapshot = snap(value, this.key);
      if (callback) callback(snapshot);
      return snapshot;
    }
    on(event, callback) {
      this.once(event === 'child_added' ? 'value' : event, snapshot => {
        if (event === 'child_added') snapshot.forEach(child => callback(child));
        else callback(snapshot);
      }).catch(console.error);
      return callback;
    }
    off() {}
    push(data) {
      const bytes = new Uint8Array(12);
      crypto.getRandomValues(bytes);
      const key = 'mysql_' + Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
      const ref = new Ref(this.path + '/' + key);
      if (data !== undefined) ref.then = (resolve, reject) =>
        ref.set(data).then(() => resolve({ key, ref }), reject);
      return ref;
    }
    set(data) { delete initialData[this.path.split('/')[0]]; return call(this.path, 'PUT', data); }
    update(data) { delete initialData[this.path.split('/')[0]]; return call(this.path, 'PATCH', data); }
    remove() { delete initialData[this.path.split('/')[0]]; return call(this.path, 'DELETE', {}); }
  }

  const app = { auth: () => authObj };
  window.firebase = window.firebase || {};
  window.firebase.apps = window.firebase.apps || [];
  window.firebase.initializeApp = function (config, name) {
    const existing = this.apps.find(item => item.name === (name || '[DEFAULT]'));
    if (existing) return existing;
    const instance = { ...app, name: name || '[DEFAULT]', auth: () => authObj };
    this.apps.push(instance);
    return instance;
  };
  window.firebase.database = function () { return { ref: path => new Ref(path) }; };
  window.firebase.auth = () => authObj;
  window.firebase.database.ServerValue = { TIMESTAMP: Date.now() };
  window.thucongvietDB = { ref: path => new Ref(path) };
  // Start checking the server session as soon as the bridge loads.
  authObj._loadSession();
})();
