/**
 * Student WebAuthn helper. Talks to laravel/passkeys JSON endpoints and
 * converts ArrayBuffers the way the browser ceremony requires.
 */
(function (global) {
  'use strict';

  function csrf() {
    var el = document.querySelector('input[name="_token"]');
    if (el && el.value) return el.value;
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function bufToB64url(buf) {
    var bytes = new Uint8Array(buf);
    var bin = '';
    for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '');
  }

  function b64urlToBuf(value) {
    var s = String(value || '').replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4) s += '=';
    var bin = atob(s);
    var buf = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) buf[i] = bin.charCodeAt(i);
    return buf;
  }

  function publicKeyFromJson(options) {
    var pk = Object.assign({}, options);
    if (pk.challenge) pk.challenge = b64urlToBuf(pk.challenge);
    if (pk.user && pk.user.id) pk.user.id = b64urlToBuf(pk.user.id);
    ['allowCredentials', 'excludeCredentials'].forEach(function (key) {
      if (!pk[key]) return;
      pk[key] = pk[key].map(function (c) {
        return Object.assign({}, c, { id: b64urlToBuf(c.id) });
      });
    });
    return pk;
  }

  function credentialToJson(cred) {
    var res = cred.response;
    var json = {
      id: cred.id,
      rawId: bufToB64url(cred.rawId),
      type: cred.type,
      response: {
        clientDataJSON: bufToB64url(res.clientDataJSON)
      }
    };
    if (res.authenticatorData) json.response.authenticatorData = bufToB64url(res.authenticatorData);
    if (res.signature) json.response.signature = bufToB64url(res.signature);
    if (res.userHandle) json.response.userHandle = bufToB64url(res.userHandle);
    if (res.attestationObject) json.response.attestationObject = bufToB64url(res.attestationObject);
    return json;
  }

  function fetchJson(url, opts) {
    opts = opts || {};
    var headers = {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': csrf()
    };
    var body = opts.body;
    if (body && typeof body === 'object') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }
    return fetch(url, {
      method: opts.method || 'GET',
      credentials: 'same-origin',
      headers: headers,
      body: body
    }).then(function (res) {
      return res.json().then(function (data) {
        if (!res.ok) {
          var msg = data.message;
          if (!msg && data.errors) {
            var first = Object.values(data.errors)[0];
            msg = Array.isArray(first) ? first[0] : first;
          }
          throw new Error(msg || 'تعذّر إكمال العملية.');
        }
        return data;
      }, function () {
        throw new Error('تعذّر إكمال العملية.');
      });
    });
  }

  function routes() {
    return global.studentPasskeyRoutes || {};
  }

  global.StudentPasskeys = {
    supported: function () {
      return !!(global.PublicKeyCredential && navigator.credentials);
    },
    login: function (remember) {
      return fetchJson(routes().loginOptions).then(function (data) {
        return navigator.credentials.get({
          publicKey: publicKeyFromJson(data.options)
        });
      }).then(function (cred) {
        if (!cred) throw new Error('أُلغي التحقق بمفتاح المرور.');
        return fetchJson(routes().login, {
          method: 'POST',
          body: { credential: credentialToJson(cred), remember: !!remember }
        });
      });
    },
    register: function (name) {
      return fetchJson(routes().registerOptions).then(function (data) {
        return navigator.credentials.create({
          publicKey: publicKeyFromJson(data.options)
        });
      }).then(function (cred) {
        if (!cred) throw new Error('أُلغي إنشاء مفتاح المرور.');
        return fetchJson(routes().register, {
          method: 'POST',
          body: { name: name, credential: credentialToJson(cred) }
        });
      });
    }
  };
})(typeof window !== 'undefined' ? window : this);
