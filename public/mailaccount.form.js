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
        var btn = e.target.closest ? e.target.closest('.mm-acc-test, .mm-acc-refresh') : null;
        if (!btn) return;
        e.preventDefault();
        var d = window.mailmanagerAccount;
        var scope = btn.closest('#mm-acc-main-root, #mm-acc-auth-root') || document;
        var res = scope.querySelector('.mm-acc-result');
        if (!d || !res) return;
        var isSync = btn.classList.contains('mm-acc-refresh');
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
            body: new URLSearchParams({ action: isSync ? 'account_refresh' : 'account_test', id: String(d.accountId) }).toString()
        }).then(function (r) { return r.json(); }).then(function (r) {
            btn.disabled = false;
            if (r && r.success) {
                var lines = (r.summary || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                var errs = (r.errors || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                res.innerHTML = '<div class="alert alert-success mb-0"><i class="ti ti-circle-check me-2"></i>' +
                    (isSync ? 'Synchronisation rapide terminée.' : 'Connexion réussie.') +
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

    // ---- Recherche des serveurs à importer, avec choix de l'entité quand elle n'est pas déterminée
    function post(params) {
        var d = window.mailmanagerAccount;
        var meta = document.querySelector('meta[property="glpi:csrf_token"]');
        return fetch(d.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Glpi-Csrf-Token': meta ? meta.getAttribute('content') : '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams(params).toString()
        }).then(function (r) { return r.json(); });
    }

    function renderScan(box, r) {
        var ents = r.entities || [];
        var entName = {};
        ents.forEach(function (e) { entName[e.id] = e.name; });
        var rows = (r.servers || []).map(function (s, i) {
            var cell, check;
            if (s.status === 'linked') {
                check = '<input type="checkbox" disabled />';
                cell = '<span class="badge bg-secondary">Déjà importé</span>';
            } else if (s.status === 'auto') {
                check = '<input type="checkbox" class="mm-scan-chk" data-ref="' + esc(s.ref) + '" checked />';
                cell = '<span class="mm-ent-auto"><span class="badge bg-success">Entité déterminée</span> ' + esc(entName[s.entities_id] || ('#' + s.entities_id)) +
                    ' <button type="button" class="btn btn-sm btn-outline-secondary mm-ent-edit ms-1" data-ref="' + esc(s.ref) + '" title="Modifier l\'entité de rattachement"><i class="ti ti-edit"></i></button></span>' +
                    '<span class="mm-ent-pick d-none"><select class="form-select form-select-sm mm-scan-ent-opt" data-ref="' + esc(s.ref) + '"><option value="0">-- Entité du domaine --</option>' +
                    ents.map(function (e) { return '<option value="' + e.id + '">' + esc(e.name) + '</option>'; }).join('') + '</select></span>';
            } else {
                check = '<input type="checkbox" class="mm-scan-chk" data-ref="' + esc(s.ref) + '" />';
                cell = '<select class="form-select form-select-sm mm-scan-ent" data-ref="' + esc(s.ref) + '"><option value="0">-- Choisir une entité --</option>' +
                    ents.map(function (e) { return '<option value="' + e.id + '">' + esc(e.name) + '</option>'; }).join('') + '</select>';
            }
            return '<tr><td>' + check + '</td><td>' + esc(s.name) + '</td><td>' + esc(s.product) + '</td><td>' +
                esc((s.domains || []).join(', ')) + '</td><td>' + cell + '</td></tr>';
        }).join('');
        if (!rows) {
            box.innerHTML = '<div class="alert alert-info mb-0">Aucun serveur à afficher (liste de serveurs à importer, droits de la clé API…).</div>';
            return;
        }
        box.innerHTML = '<div class="table-responsive"><table class="table table-sm"><thead><tr><th></th><th>Serveur</th><th>Produit</th><th>Domaines</th><th>Entité</th></tr></thead><tbody>' +
            rows + '</tbody></table></div><button type="button" class="btn btn-primary" id="mm-scan-import"><i class="ti ti-download me-1"></i>Importer la sélection</button><div id="mm-scan-out" class="mt-2"></div>';
    }

    document.addEventListener('click', function (e) {
        var edit = e.target.closest ? e.target.closest('.mm-ent-edit') : null;
        if (edit) {
            e.preventDefault();
            var cellEl = edit.closest('td');
            cellEl.querySelector('.mm-ent-auto').classList.add('d-none');
            cellEl.querySelector('.mm-ent-pick').classList.remove('d-none');
            return;
        }
        var d = window.mailmanagerAccount;
        var scanBtn = e.target.closest ? e.target.closest('#mm-acc-scan') : null;
        var impBtn = e.target.closest ? e.target.closest('#mm-scan-import') : null;
        if (!d || (!scanBtn && !impBtn)) return;
        e.preventDefault();
        var box = document.getElementById('mm-acc-scan-result');
        if (scanBtn) {
            scanBtn.disabled = true;
            box.innerHTML = '<div class="alert alert-info mb-0"><i class="ti ti-loader me-2"></i>Recherche en cours (interrogation de l\'hébergeur)…</div>';
            post({ action: 'account_scan', id: String(d.accountId) }).then(function (r) {
                scanBtn.disabled = false;
                if (r && r.success) { renderScan(box, r); }
                else { box.innerHTML = '<div class="alert alert-danger mb-0">Échec : ' + esc((r && r.message) || 'erreur') + '</div>'; }
            }).catch(function () { scanBtn.disabled = false; box.innerHTML = '<div class="alert alert-danger mb-0">Erreur de communication.</div>'; });
            return;
        }
        var sel = {};
        var missing = false;
        box.querySelectorAll('.mm-scan-chk:checked').forEach(function (c) {
            var ref = c.getAttribute('data-ref');
            var entSel = box.querySelector('.mm-scan-ent[data-ref="' + ref.replace(/"/g, '\\"') + '"]');
            var optSel = box.querySelector('.mm-scan-ent-opt[data-ref="' + ref.replace(/"/g, '\\"') + '"]');
            var ent = entSel ? parseInt(entSel.value, 10) || 0 : (optSel ? parseInt(optSel.value, 10) || 0 : 0);
            if (entSel && ent <= 0) { missing = true; }
            sel[ref] = ent;
        });
        var out = document.getElementById('mm-scan-out');
        if (missing) { out.innerHTML = '<div class="alert alert-warning mb-0">Choisissez une entité pour chaque serveur coché.</div>'; return; }
        if (!Object.keys(sel).length) { out.innerHTML = '<div class="alert alert-warning mb-0">Aucun serveur sélectionné.</div>'; return; }
        impBtn.disabled = true;
        out.innerHTML = '<div class="alert alert-info mb-0"><i class="ti ti-loader me-2"></i>Import en cours…</div>';
        post({ action: 'account_import', id: String(d.accountId), selection: JSON.stringify(sel) }).then(function (r) {
            impBtn.disabled = false;
            if (r && r.success) {
                var lines = (r.summary || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                var errs = (r.errors || []).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('');
                out.innerHTML = '<div class="alert alert-success mb-0"><ul class="mb-0">' + lines + '</ul></div>' +
                    (errs ? '<div class="alert alert-warning mt-2 mb-0">Avertissements :<ul class="mb-0">' + errs + '</ul></div>' : '');
            } else {
                out.innerHTML = '<div class="alert alert-danger mb-0">Échec : ' + esc((r && r.message) || 'erreur') + '</div>';
            }
        }).catch(function () { impBtn.disabled = false; out.innerHTML = '<div class="alert alert-danger mb-0">Erreur de communication.</div>'; });
    }, true);

    function tryInit() { initAuth(); }
    tryInit();
    document.addEventListener('DOMContentLoaded', tryInit);
    if (window.MutationObserver) {
        new MutationObserver(tryInit).observe(document.documentElement, { childList: true, subtree: true });
    }
})();
