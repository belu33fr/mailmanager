/**
 * mailserver.form.js — fiche Serveur mail (onglets natifs GLPI, contenus insérés en AJAX).
 *  - onglet principal : contact technique déduit du compte administrateur
 *  - onglet Paramétrage : port par défaut selon le chiffrement
 *  - onglet Organisation : sélecteur de domaines (Ajouter / Retirer / Efface liste)
 * Chaque init est idempotent ; elles sont relancées à chaque insertion de contenu.
 */
(function () {
    'use strict';

    var $ = window.jQuery;
    function getData() { return window.mailmanagerServer || {}; }

    function initDomains() {
        var avail    = document.getElementById('mm-dom-available');
        var selected = document.getElementById('mm-dom-selected');
        var addBtn   = document.getElementById('mm-dom-add');
        var delBtn   = document.getElementById('mm-dom-remove');
        var counter  = document.getElementById('mm-dom-count');
        if (!avail || !selected || !addBtn || !delBtn) return;
        if (avail.dataset.mmInit === '1') return;
        avail.dataset.mmInit = '1';

        // Liste déroulante avec zone de recherche (select2 est fourni par GLPI)
        if ($ && $.fn && $.fn.select2) {
            $(avail).select2({
                width: '100%',
                placeholder: avail.getAttribute('data-placeholder') || '',
                allowClear: true,
            });
        }

        function sortSelect(select) {
            var opts = Array.prototype.slice.call(select.options).filter(function (o) { return o.value !== ''; });
            opts.sort(function (a, b) { return a.text.localeCompare(b.text, 'fr', { sensitivity: 'base' }); });
            opts.forEach(function (o) { select.appendChild(o); });
        }

        function refresh() {
            if ($ && $.fn && $.fn.select2) {
                $(avail).val('').trigger('change.select2');
            } else {
                avail.value = '';
            }
            if (counter) {
                var n = selected.options.length;
                counter.textContent = n + (n > 1 ? ' domaines liés' : ' domaine lié');
            }
        }

        function add() {
            var opt = avail.options[avail.selectedIndex];
            if (!opt || opt.value === '') return;
            opt.selected = true;
            selected.appendChild(opt);
            sortSelect(selected);
            refresh();
        }

        function removeSelected() {
            Array.prototype.slice.call(selected.selectedOptions).forEach(function (opt) {
                opt.selected = false;
                avail.appendChild(opt);
            });
            sortSelect(avail);
            refresh();
        }

        function clearAll() {
            if (!selected.options.length) return;
            if (!window.confirm('Vider toute la liste des domaines liés à ce serveur ?')) return;
            Array.prototype.slice.call(selected.options).forEach(function (opt) {
                opt.selected = false;
                avail.appendChild(opt);
            });
            sortSelect(avail);
            refresh();
        }

        // Écouteurs délégués sur document : robustes même si le DOM est remanié (select2, onglets)
        if (!window.__mmDomBound) {
            window.__mmDomBound = true;
            document.addEventListener('click', function (e) {
                var t = e.target.closest ? e.target.closest('#mm-dom-add, #mm-dom-remove, #mm-dom-clear') : null;
                if (!t) return;
                e.preventDefault();
                if (t.id === 'mm-dom-add') window.mmDomActions.add();
                else if (t.id === 'mm-dom-remove') window.mmDomActions.remove();
                else window.mmDomActions.clear();
            });
            document.addEventListener('dblclick', function (e) {
                if (e.target.closest && e.target.closest('#mm-dom-selected')) window.mmDomActions.remove();
            });
            document.addEventListener('submit', function (e) {
                var sel = document.getElementById('mm-dom-selected');
                if (sel && e.target.contains(sel)) {
                    Array.prototype.forEach.call(sel.options, function (o) { o.selected = true; });
                }
            }, true);
        }
        window.mmDomActions = { add: add, remove: removeSelected, clear: clearAll };
        refresh();
    }

    // ------------------------------------------------------------------
    // Contact technique : déduit du compte d'accès, modifiable à la main
    // ------------------------------------------------------------------
    function initTechContact() {
        var data = getData();
        var account = document.querySelector('select[name="plugin_accounts_accounts_id"]');
        var tech    = document.querySelector('select[name="users_id_tech"]');
        var hint    = document.getElementById('mm-tech-hint');
        var hintRow = document.getElementById('mm-tech-hint');
        if (!account || !tech || !data.ajaxUrl) return;
        if (tech.dataset.mmInit === '1') return;
        tech.dataset.mmInit = '1';

        var programmatic = false;

        function showHint(text) {
            if (!hint || !hintRow) return;
            hint.textContent = text;
            hintRow.style.display = text ? '' : 'none';
        }

        function setUser(id, label) {
            programmatic = true;
            if (!Array.prototype.some.call(tech.options, function (o) { return o.value === String(id); })) {
                tech.add(new Option(label, id, true, true));
            }
            if ($) { $(tech).val(String(id)).trigger('change'); } else { tech.value = String(id); }
            programmatic = false;
            tech.dataset.mmAuto = '1';
        }

        function fromAccount(initial) {
            var accountId = parseInt(account.value, 10) || 0;
            if (accountId <= 0) return;
            var hasValue = !!tech.value && tech.value !== '0';
            // Ne jamais écraser un choix fait à la main
            if (hasValue && tech.dataset.mmAuto !== '1') return;

            fetch(data.ajaxUrl + '?action=account_user&accounts_id=' + accountId, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.users_id) {
                        setUser(d.users_id, d.name || ('#' + d.users_id));
                        showHint('Proposé d\'après le compte d\'accès — modifiable.');
                    } else if (!initial) {
                        showHint('Aucun utilisateur GLPI n\'est rattaché à ce compte : choisissez le contact technique.');
                    }
                })
                .catch(function () { /* silencieux : le choix manuel reste possible */ });
        }

        if ($) {
            $(account).on('change select2:select', function () { fromAccount(false); });
            $(tech).on('change', function () {
                if (!programmatic) { tech.dataset.mmAuto = '0'; showHint(''); }
            });
        } else {
            account.addEventListener('change', function () { fromAccount(false); });
        }

        // Fiche déjà remplie : afficher le message si le contact est bien celui du compte
        var accId = parseInt(account.value, 10) || 0;
        if (accId > 0 && tech.value && tech.value !== '0') {
            fetch(data.ajaxUrl + '?action=account_user&accounts_id=' + accId, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d && d.users_id && String(d.users_id) === String(tech.value)) {
                        tech.dataset.mmAuto = '1';
                        showHint('Proposé d\'après le compte d\'accès — modifiable.');
                    }
                })
                .catch(function () { /* silencieux */ });
        }

        // Contact vide au chargement alors qu'un compte est choisi : proposer
        if ((!tech.value || tech.value === '0') && account.value && account.value !== '0') {
            fromAccount(true);
        }
    }

    
    // Mot de passe identique : visible pour SMTP seulement, forcé pour Exchange / MS365
    function initParams() {
        var wrap = document.getElementById('mm-params');
        if (!wrap || wrap.dataset.mmInit === '1') return;
        wrap.dataset.mmInit = '1';
        var pwTypes = [];
        try { pwTypes = JSON.parse(wrap.getAttribute('data-pwtypes') || '[]'); } catch (e) { /* ignore */ }
        var typeSel = document.getElementById('mm-server-type');
        var pw = document.getElementById('mm-password-in-out-section');
        var type = wrap.getAttribute('data-type');
        function applyType() {
            if (pw) pw.style.display = pwTypes.indexOf(type) >= 0 ? '' : 'none';
            if (type === 'exchange' || type === 'ms365') {
                var cb = document.querySelector('input[type="checkbox"][name="password_in_out"]');
                if (cb) cb.checked = true;
            }
        }
        if (typeSel) {
            type = typeSel.value;
            typeSel.addEventListener('change', function () { type = typeSel.value; applyType(); });
        }
        applyType();
    }

    // Liste des protocoles du serveur : ajout / sélection / paramètres / suppression
    function initProtocols() {
        var root = document.getElementById('mm-protocols');
        if (!root || root.dataset.mmInit === '1') return;
        root.dataset.mmInit = '1';

        var cfg = {};
        try { cfg = JSON.parse(root.getAttribute('data-config') || '{}'); } catch (e) { cfg = {}; }
        var catalog = cfg.catalog || {}, encLabels = cfg.encLabels || {};
        var list    = [].concat(cfg.current || []);
        var elList = document.getElementById('mm-proto-list');
        var elAvail = document.getElementById('mm-proto-avail');
        var elAdd = document.getElementById('mm-proto-add');
        var elHint = document.getElementById('mm-proto-hint');
        var elJson = document.getElementById('mm-proto-json');
        var elEmpty = document.getElementById('mm-proto-empty');
        var elDetail = document.getElementById('mm-proto-detail');
        var elTitle = document.getElementById('mm-proto-title');
        var elActive = document.getElementById('mm-proto-active');
        var elEnc = document.getElementById('mm-proto-enc');
        var elPort = document.getElementById('mm-proto-port');
        var elDel = document.getElementById('mm-proto-del');
        var elSpa = document.getElementById('mm-proto-spa');
        var elSpaRow = document.getElementById('mm-proto-spa-row');
        var selected = null;

        function serverType() {
            var sel = document.getElementById('mm-server-type');
            return sel ? sel.value : (document.getElementById('mm-params') || {}).dataset.type;
        }
        function label(p) { return (catalog[p] && catalog[p].label) || p; }
        function find(p) { for (var i = 0; i < list.length; i++) { if (list[i].protocol === p) return list[i]; } return null; }
        function summary(r) {
            return label(r.protocol) + ' — ' + r.port + ' (' + (encLabels[r.encryption] || r.encryption) + ')' + (r.is_active ? '' : ' — inactif');
        }
        function sync() { elJson.value = JSON.stringify(list); }

        function renderList() {
            elList.innerHTML = '';
            list.forEach(function (r) {
                var o = document.createElement('option');
                o.value = r.protocol; o.textContent = summary(r);
                if (r.protocol === selected) o.selected = true;
                elList.appendChild(o);
            });
            sync();
        }
        function renderAvail() {
            var allowed = [].concat(cfg.base || []);
            var extra = (cfg.extra || {})[serverType()] || [];
            allowed = allowed.concat(extra);
            elAvail.innerHTML = '';
            allowed.forEach(function (p) {
                if (find(p)) return;
                var o = document.createElement('option');
                o.value = p; o.textContent = label(p);
                elAvail.appendChild(o);
            });
            var none = !elAvail.options.length;
            elAvail.disabled = none; elAdd.disabled = none;
            elHint.textContent = (extra.length ? '' : '') + (none ? 'Tous les protocoles disponibles sont déjà dans la liste.' : '');
        }
        function renderDetail() {
            var r = selected ? find(selected) : null;
            elEmpty.style.display  = r ? 'none' : '';
            elDetail.style.display = r ? '' : 'none';
            if (!r) return;
            elTitle.textContent = 'Paramétrages pour ' + label(r.protocol);
            var hasSpa = !!(catalog[r.protocol] && catalog[r.protocol].spa);
            elSpaRow.style.display = hasSpa ? '' : 'none';
            elSpa.checked = hasSpa && !!r.spa;
            elActive.checked = !!r.is_active;
            elEnc.innerHTML = '';
            Object.keys((catalog[r.protocol] || {}).ports || {}).forEach(function (enc) {
                var o = document.createElement('option');
                o.value = enc; o.textContent = encLabels[enc] || enc;
                if (enc === r.encryption) o.selected = true;
                elEnc.appendChild(o);
            });
            elPort.value = r.port;
        }
        function refresh() { renderList(); renderAvail(); renderDetail(); }

        elAdd.addEventListener('click', function () {
            var p = elAvail.value;
            if (!p || find(p)) return;
            var ports = (catalog[p] || {}).ports || {};
            var enc = ports.ssl_tls ? 'ssl_tls' : Object.keys(ports)[0];
            list.push({ protocol: p, encryption: enc, port: ports[enc] || 0, is_active: 1, spa: 0 });
            selected = p;
            refresh();
        });
        elList.addEventListener('change', function () { selected = elList.value || null; renderDetail(); });
        elDel.addEventListener('click', function () {
            if (!selected) return;
            list = list.filter(function (r) { return r.protocol !== selected; });
            selected = null;
            refresh();
        });
        elActive.addEventListener('change', function () {
            var r = find(selected); if (r) { r.is_active = elActive.checked ? 1 : 0; renderList(); }
        });
        elSpa.addEventListener('change', function () {
            var r = find(selected); if (r) { r.spa = elSpa.checked ? 1 : 0; }
        });
        elEnc.addEventListener('change', function () {
            var r = find(selected); if (!r) return;
            r.encryption = elEnc.value;
            var def = ((catalog[r.protocol] || {}).ports || {})[r.encryption];
            if (def) { r.port = def; elPort.value = def; }
            renderList();
        });
        elPort.addEventListener('input', function () {
            var r = find(selected); if (r) { r.port = parseInt(elPort.value, 10) || 0; renderList(); }
        });
        var typeSel = document.getElementById('mm-server-type');
        function pruneNotAllowed() {
            var allowed = [].concat(cfg.base || []).concat((cfg.extra || {})[serverType()] || []);
            var removed = [];
            list = list.filter(function (r) {
                if (allowed.indexOf(r.protocol) >= 0) return true;
                removed.push(label(r.protocol));
                return false;
            });
            if (selected && !find(selected)) selected = null;
            return removed;
        }
        if (typeSel) {
            typeSel.addEventListener('change', function () {
                var removed = pruneNotAllowed();
                refresh();
                if (removed.length) {
                    elHint.textContent = 'Retiré(s), non disponible(s) pour ce type de serveur : ' + removed.join(', ') + '.';
                }
            });
        }
        pruneNotAllowed();
        refresh();
    }

    // Webmail : URL lisible/copiable, création rapide d'un lien externe
    function initWebmail() {
        var box = document.getElementById('mm-webmail-box');
        if (!box || box.dataset.mmInit === '1') return;
        box.dataset.mmInit = '1';

        var itemId = parseInt(box.getAttribute('data-item-id'), 10) || 0;
        var select = document.getElementById('mm-webmail-select');
        var openBtn = document.getElementById('mm-webmail-open');
        var urlBox = document.getElementById('mm-webmail-url');
        var copyBtn = document.getElementById('mm-webmail-copy');

        function csrf() {
            var m = document.querySelector('meta[property="glpi:csrf_token"]');
            return m ? m.getAttribute('content') : '';
        }
        function showUrl(url) {
            if (urlBox) { urlBox.value = url || ''; urlBox.style.display = url ? '' : 'none'; }
            if (openBtn) { openBtn.href = url || '#'; openBtn.style.display = url ? '' : 'none'; }
            if (copyBtn) { copyBtn.style.display = url ? '' : 'none'; }
        }
        function refreshUrl() {
            var ref = select ? select.value : '';
            if (!itemId || !ref || !getData().ajaxUrl) { showUrl(''); return; }
            fetch(getData().ajaxUrl + '?action=link_url&items_id=' + itemId + '&ref=' + encodeURIComponent(ref), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { showUrl(d && d.url); })
                .catch(function () { /* silencieux */ });
        }
        if (select) { select.addEventListener('change', refreshUrl); }
        if (urlBox) { urlBox.addEventListener('click', function () { urlBox.select(); }); }
        if (copyBtn) {
            copyBtn.addEventListener('click', function () {
                if (!urlBox) return;
                urlBox.select();
                var done = function () {
                    var i = copyBtn.querySelector('i');
                    if (i) { i.className = 'ti ti-check'; setTimeout(function () { i.className = 'ti ti-copy'; }, 1200); }
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(urlBox.value).then(done, function () { document.execCommand('copy'); done(); });
                } else { document.execCommand('copy'); done(); }
            });
        }

        var btn = document.getElementById('mm-link-create');
        var modalEl = document.getElementById('mm-link-modal');
        if (!btn || !modalEl || !window.bootstrap || !bootstrap.Modal) return;
        var modal = new bootstrap.Modal(modalEl, { backdrop: 'static' });
        var nameEl = document.getElementById('mm-lc-name');
        var linkEl = document.getElementById('mm-lc-link');
        var errEl = document.getElementById('mm-lc-error');
        var saveBtn = document.getElementById('mm-lc-save');
        btn.addEventListener('click', function () {
            nameEl.value = ''; linkEl.value = ''; errEl.style.display = 'none';
            modal.show();
            setTimeout(function () { nameEl.focus(); }, 300);
        });
        saveBtn.addEventListener('click', function () {
            errEl.style.display = 'none';
            saveBtn.disabled = true;
            fetch(getData().ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Glpi-Csrf-Token': csrf(),
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({ action: 'link_create', name: nameEl.value, link: linkEl.value, items_id: String(itemId) }).toString()
            }).then(function (r) { return r.json(); }).then(function (d) {
                saveBtn.disabled = false;
                if (!d || !d.id) {
                    errEl.textContent = (d && d.error) || 'Erreur';
                    errEl.style.display = '';
                    return;
                }
                if (select) {
                    var grp = document.getElementById('mm-webmail-manual-group') || select;
                    var opt = new Option(d.name, d.ref, true, true);
                    grp.appendChild(opt);
                    select.value = d.ref;
                    select.dispatchEvent(new Event('change'));
                }
                modal.hide();
                refreshUrl();
                // l'onglet « Liens externes » doit se recharger à sa prochaine ouverture
                if (window.jQuery) { window.jQuery('[data-glpi-tab-content][id*="MailServerLinks"]').empty(); }
            }).catch(function () {
                saveBtn.disabled = false;
                errEl.textContent = 'Erreur réseau'; errEl.style.display = '';
            });
        });
    }

    // Onglet Liens externes : suppression d'un lien (local ou externe) sans quitter la fiche
    if (!window.mmLinkDelBound) {
        window.mmLinkDelBound = true;
        document.addEventListener('click', function (e) {
            var f = e.target.closest ? e.target.closest('.mm-link-del-btn') : null;
            if (!f) return;
            e.preventDefault();
            e.stopPropagation();
            if (!window.confirm(f.getAttribute('data-confirm') || 'Supprimer ce lien ?')) return;
            var meta = document.querySelector('meta[property="glpi:csrf_token"]');
            var id = f.getAttribute('data-id');
            f.disabled = true;
            fetch(f.getAttribute('data-action'), {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'manual',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Glpi-Csrf-Token': meta ? meta.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({ id: id, purge: '1' }).toString()
            }).then(function (r) {
                if (r && !r.ok && r.type !== 'opaqueredirect') { throw new Error('http ' + r.status); }
                var tr = f.closest('tr');
                if (tr) tr.remove();
                // l'onglet Paramétrage (liste Webmail) doit se recharger à sa prochaine ouverture
                if (window.jQuery) { window.jQuery('[data-glpi-tab-content][id*="MailServerTab"]').empty(); }
            }).catch(function () {
                f.disabled = false;
                window.alert('Erreur lors de la suppression');
            });
        }, true);
    }

    // Onglet Liens : création rapide d'un lien externe dynamique (modale, rechargement de la fiche ensuite)
    if (!window.mmExtLinkBound) {
        window.mmExtLinkBound = true;
        document.addEventListener('click', function (e) {
            var t = e.target.closest ? e.target.closest('#mm-extlink-open, #mm-xl-save') : null;
            if (!t) return;
            e.preventDefault();
            var modalEl = document.getElementById('mm-extlink-modal');
            if (!modalEl || !window.bootstrap) return;
            var modal = bootstrap.Modal.getOrCreateInstance(modalEl, { backdrop: 'static' });
            var nameEl = document.getElementById('mm-xl-name');
            var linkEl = document.getElementById('mm-xl-link');
            var errEl = document.getElementById('mm-xl-error');
            if (t.id === 'mm-extlink-open') {
                nameEl.value = ''; linkEl.value = ''; errEl.style.display = 'none';
                modal.show();
                setTimeout(function () { nameEl.focus(); }, 300);
                return;
            }
            var meta = document.querySelector('meta[property="glpi:csrf_token"]');
            t.disabled = true;
            fetch(getData().ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Glpi-Csrf-Token': meta ? meta.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({ action: 'extlink_create', name: nameEl.value, link: linkEl.value }).toString()
            }).then(function (r) { return r.json(); }).then(function (d) {
                t.disabled = false;
                if (!d || !d.id) { errEl.textContent = (d && d.error) || 'Erreur'; errEl.style.display = ''; return; }
                modal.hide();
                window.location.reload();
            }).catch(function () { t.disabled = false; errEl.textContent = 'Erreur réseau'; errEl.style.display = ''; });
        }, true);
    }

    // Fiche serveur : synchronisation du serveur avec son hébergeur
    if (!window.mmSrvSyncBound) {
        window.mmSrvSyncBound = true;
        document.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('#mm-srv-sync') : null;
            if (!b) return;
            e.preventDefault();
            var out = document.getElementById('mm-srv-sync-result');
            var meta = document.querySelector('meta[property="glpi:csrf_token"]');
            b.disabled = true;
            out.innerHTML = '<div class="alert alert-info mb-0">Synchronisation en cours…</div>';
            fetch(b.getAttribute('data-url'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Glpi-Csrf-Token': meta ? meta.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({ action: 'server_sync', id: b.getAttribute('data-id') }).toString()
            }).then(function (r) { return r.json(); }).then(function (r) {
                b.disabled = false;
                if (r && r.success) {
                    out.innerHTML = '<div class="alert alert-success mb-0">Serveur synchronisé. Rechargement…</div>';
                    setTimeout(function () { window.location.reload(); }, 800);
                } else {
                    out.innerHTML = '<div class="alert alert-danger mb-0">Échec : ' + String((r && r.message) || 'erreur').replace(/</g, '&lt;') + '</div>';
                }
            }).catch(function () { b.disabled = false; out.innerHTML = '<div class="alert alert-danger mb-0">Erreur de communication.</div>'; });
        }, true);
    }

    // Fiche serveur : petit « i » d'aide à côté du libellé Nom
    function initNameHelp() {
        var h = document.getElementById('mm-name-help');
        if (!h || h.dataset.mmInit === '1') return;
        var input = document.querySelector('input[name="name"]');
        var label = input && (input.id ? document.querySelector('label[for="' + input.id + '"]') : null);
        if (!label) return;
        h.dataset.mmInit = '1';
        var i = document.createElement('i');
        i.className = 'ti ti-info-circle text-muted ms-1';
        i.setAttribute('title', h.getAttribute('data-text') || '');
        i.setAttribute('data-bs-toggle', 'tooltip');
        label.appendChild(i);
        if (window.bootstrap && window.bootstrap.Tooltip) { new window.bootstrap.Tooltip(i); }
    }

    function tryInit() {
        initNameHelp(); initDomains(); initTechContact(); initParams(); initProtocols(); initWebmail(); }
    tryInit();
    document.addEventListener('DOMContentLoaded', tryInit);
    if (window.MutationObserver) {
        new MutationObserver(tryInit).observe(document.documentElement, { childList: true, subtree: true });
    }
})();
