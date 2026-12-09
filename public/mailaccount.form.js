/* mailaccount.form.js — fiche « Hébergeur mail » : endpoint et identifiants (onglet Authentification),
 * test de connexion (fiche de base et onglet). Données : window.mailmanagerAccount (injecté par les gabarits).
 * Les onglets GLPI sont chargés en AJAX : initialisation idempotente + écouteur de clic délégué. */
(function () {
    'use strict';

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function initAuth() {
        var d = window.mailmanagerAccount;
        var root = document.getElementById('mm-acc-auth-root');
        if (!d || !root || root.dataset.mmInit === '1') return;
        root.dataset.mmInit = '1';

        var ep = document.getElementById('mm-acc-endpoint');
        var box = document.getElementById('mm-acc-credentials');
        var cfg = d.providers[d.currentProvider];

        if (!cfg) {
            box.innerHTML = '<div class="alert alert-info">Choisissez et enregistrez d\'abord le type d\'hébergeur dans l\'onglet Hébergeur.</div>';
            return;
        }

        Object.keys(cfg.endpoints).forEach(function (k) {
            ep.add(new Option(cfg.endpoints[k], k, false, k === d.currentEndpoint));
        });
        if (!d.currentEndpoint && Object.keys(cfg.endpoints).length === 1) ep.selectedIndex = 1;

        var html = '';
        cfg.fields.forEach(function (f) {
            var defined = d.definedKeys.indexOf(f.key) !== -1;
            var isPwd = f.type === 'password';
            html += '<div class="mb-3 row"><label class="col-xxl-4 col-form-label">' + esc(f.label) +
                (f.required && !defined ? ' *' : '') + '</label><div class="col-xxl-8">' +
                '<input class="form-control" autocomplete="off" name="cred_' + esc(f.key) + '" type="' + (isPwd ? 'password' : 'text') +
                '" value="' + esc(isPwd ? '' : ((d.values && d.values[f.key]) || '')) +
                '" placeholder="' + (defined && isPwd ? '•••••••• (enregistré, inchangé)' : '') + '" />' +
                (f.help ? '<div class="form-text">' + esc(f.help) + '</div>' : '') + '</div></div>';
        });
        html += '<div class="text-muted small mb-2">Laissez un champ secret vide pour conserver la valeur enregistrée.</div>';
        box.innerHTML = html;
    }

    // Actions AJAX : test de connexion (.mm-acc-test) et synchronisation (.mm-acc-sync).
    // Résultat affiché dans .mm-acc-result voisin.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.mm-acc-test, .mm-acc-sync') : null;
        if (!btn) return;
        e.preventDefault();
        var d = window.mailmanagerAccount;
        var scope = btn.closest('#mm-acc-main-root, #mm-acc-auth-root') || document;
        var res = scope.querySelector('.mm-acc-result');
        if (!d || !res) return;
        var isSync = btn.classList.contains('mm-acc-sync');
        var meta = document.querySelector('meta[property="glpi:csrf_token"]');
        btn.disabled = true;
        res.innerHTML = '<div class="alert alert-info mb-0"><i class="ti ti-loader me-2"></i>' +
            (isSync ? 'Synchronisation en cours (peut durer un moment)…' : 'Test en cours…') + '</div>';
        fetch(d.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Glpi-Csrf-Token': meta ? meta.getAttribute('content') : '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({ action: isSync ? 'account_sync' : 'account_test', id: String(d.accountId) }).toString()
        }).then(function (r) { return r.json(); }).then(function (r) {
            btn.disabled = false;
            if (r && r.success) {
                var lines = (r.summary || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                var errs = (r.errors || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                res.innerHTML = '<div class="alert alert-success mb-0"><i class="ti ti-circle-check me-2"></i>' +
                    (isSync ? 'Synchronisation terminée.' : 'Connexion réussie.') +
                    (lines ? '<ul class="mb-0 mt-2">' + lines + '</ul>' : '') + '</div>' +
                    (errs ? '<div class="alert alert-warning mt-2 mb-0">Avertissements :<ul class="mb-0">' + errs + '</ul></div>' : '');
            } else {
                res.innerHTML = '<div class="alert alert-danger mb-0"><i class="ti ti-alert-triangle me-2"></i>Échec : ' +
                    esc((r && r.message) || 'erreur') + '</div>';
            }
        }).catch(function () {
            btn.disabled = false;
            res.innerHTML = '<div class="alert alert-danger mb-0">Erreur de communication.</div>';
        });
    }, true);

    function tryInit() { initAuth(); }
    tryInit();
    document.addEventListener('DOMContentLoaded', tryInit);
    if (window.MutationObserver) {
        new MutationObserver(tryInit).observe(document.documentElement, { childList: true, subtree: true });
    }
})();
