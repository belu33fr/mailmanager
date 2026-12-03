/* mailaccount.form.js — formulaire « Hébergeur mail » : endpoints et identifiants selon l'hébergeur,
 * test de connexion. Données dans window.mailmanagerAccount (injecté par le gabarit). */
(function () {
    'use strict';

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function init() {
        var d = window.mailmanagerAccount;
        var prov = document.getElementById('mm-acc-provider');
        var ep = document.getElementById('mm-acc-endpoint');
        var box = document.getElementById('mm-acc-credentials');
        if (!d || !prov || !ep || !box || prov.dataset.mmInit === '1') return;
        prov.dataset.mmInit = '1';

        // Liste des hébergeurs
        Object.keys(d.providers).forEach(function (type) {
            var o = new Option(d.providers[type].label || type, type, false, type === d.currentProvider);
            prov.add(o);
        });

        function renderProvider(type, keepEndpoint) {
            var cfg = d.providers[type];
            // Endpoints
            ep.innerHTML = '';
            var ph = new Option('-- Choisir un endpoint --', '', true, true);
            ph.disabled = true;
            ep.add(ph);
            var eps = cfg ? cfg.endpoints : {};
            Object.keys(eps).forEach(function (k) {
                ep.add(new Option(eps[k], k, false, keepEndpoint && k === d.currentEndpoint));
            });
            if (!keepEndpoint && Object.keys(eps).length === 1) ep.selectedIndex = 1;
            // Identifiants
            var html = '';
            (cfg ? cfg.fields : []).forEach(function (f) {
                var defined = d.accountId > 0 && d.definedKeys.indexOf(f.key) !== -1;
                html += '<div class="mb-3 row"><label class="col-xxl-4 col-form-label">' + esc(f.label) +
                    (f.required && !defined ? ' *' : '') + '</label><div class="col-xxl-8">' +
                    '<input class="form-control" autocomplete="off" name="cred_' + esc(f.key) + '" type="' +
                    (f.type === 'password' ? 'password' : 'text') + '" value="' + esc(f.type === 'password' ? '' : ((d.values && d.values[f.key]) || '')) +
                    '" placeholder="' + (defined && f.type === 'password' ? '•••••••• (enregistré, inchangé)' : '') + '" />' +
                    (f.help ? '<div class="form-text">' + esc(f.help) + '</div>' : '') + '</div></div>';
            });
            if (cfg && d.accountId > 0) {
                html += '<div class="text-muted small mb-2">Laissez un champ vide pour conserver la valeur enregistrée.</div>';
            }
            box.innerHTML = html;
        }

        prov.addEventListener('change', function () { renderProvider(prov.value, false); });
        if (d.currentProvider) renderProvider(d.currentProvider, true);

        // Test de connexion
        var test = document.getElementById('mm-acc-test');
        var res = document.getElementById('mm-acc-result');
        if (test && res) {
            test.addEventListener('click', function () {
                var meta = document.querySelector('meta[property="glpi:csrf_token"]');
                test.disabled = true;
                res.innerHTML = '<div class="alert alert-info mb-0"><i class="ti ti-loader me-2"></i>Test en cours…</div>';
                fetch(d.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Glpi-Csrf-Token': meta ? meta.getAttribute('content') : '',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: new URLSearchParams({ action: 'account_test', id: String(d.accountId) }).toString()
                }).then(function (r) { return r.json(); }).then(function (r) {
                    test.disabled = false;
                    if (r && r.success) {
                        var lines = (r.summary || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                        res.innerHTML = '<div class="alert alert-success mb-0"><i class="ti ti-circle-check me-2"></i>Connexion réussie.' +
                            (lines ? '<ul class="mb-0 mt-2">' + lines + '</ul>' : '') + '</div>';
                    } else {
                        res.innerHTML = '<div class="alert alert-danger mb-0"><i class="ti ti-alert-triangle me-2"></i>Échec : ' +
                            esc((r && r.message) || 'erreur') + '</div>';
                    }
                }).catch(function () {
                    test.disabled = false;
                    res.innerHTML = '<div class="alert alert-danger mb-0">Erreur de communication.</div>';
                });
            });
        }
    }

    function tryInit() { init(); }
    tryInit();
    document.addEventListener('DOMContentLoaded', tryInit);
    if (window.MutationObserver) {
        new MutationObserver(tryInit).observe(document.documentElement, { childList: true, subtree: true });
    }
})();
