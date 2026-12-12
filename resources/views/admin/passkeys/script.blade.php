<script>
window.QalamPasskeys = window.QalamPasskeys || (function () {
    var toBuffer = function (value) {
        var base64 = value.replace(/-/g, '+').replace(/_/g, '/');
        base64 += '==='.slice((base64.length + 3) % 4);
        return Uint8Array.from(atob(base64), function (c) { return c.charCodeAt(0); }).buffer;
    };
    var toText = function (buffer) {
        var bytes = new Uint8Array(buffer), text = '';
        for (var i = 0; i < bytes.length; i++) { text += String.fromCharCode(bytes[i]); }
        return btoa(text).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    };
    var post = function (url, body) {
        var token = document.querySelector('meta[name="csrf-token"]');
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.content : ''},
            body: JSON.stringify(body || {})
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                if (!response.ok) { throw new Error(data.message || @js(__('security.passkeys.failed'))); }
                return data;
            });
        });
    };
    var cancelled = function (error) { return error && (error.name === 'NotAllowedError' || error.name === 'AbortError'); };
    return {
        supported: !!(window.PublicKeyCredential && navigator.credentials),
        cancelled: cancelled,
        post: post,
        create: function (optionsUrl, storeUrl, name) {
            return post(optionsUrl).then(function (options) {
                var key = options.publicKey;
                key.challenge = toBuffer(key.challenge);
                key.user.id = toBuffer(key.user.id);
                (key.excludeCredentials || []).forEach(function (c) { c.id = toBuffer(c.id); });
                return navigator.credentials.create(options);
            }).then(function (credential) {
                return post(storeUrl, {name: name, response: {
                    clientDataJSON: toText(credential.response.clientDataJSON),
                    attestationObject: toText(credential.response.attestationObject),
                    transports: credential.response.getTransports ? credential.response.getTransports() : []
                }});
            });
        },
        assert: function (optionsUrl) {
            return post(optionsUrl).then(function (options) {
                var key = options.publicKey;
                key.challenge = toBuffer(key.challenge);
                (key.allowCredentials || []).forEach(function (c) { c.id = toBuffer(c.id); });
                return navigator.credentials.get(options);
            }).then(function (credential) {
                return {
                    id: toText(credential.rawId),
                    clientDataJSON: toText(credential.response.clientDataJSON),
                    authenticatorData: toText(credential.response.authenticatorData),
                    signature: toText(credential.response.signature)
                };
            });
        }
    };
})();
</script>
