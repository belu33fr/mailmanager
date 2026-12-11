<?php

/**
 * MailManager — endpoint AJAX des formulaires (serveur et boîte mail).
 *
 * Lecture (GET) :
 *   action=account_user&accounts_id=N   utilisateur GLPI rattaché à un compte (plugin Accounts)
 *   action=user_info&users_id=N         données d'un utilisateur pour pré-remplir la boîte
 *   action=user_by_email&email=...      utilisateur GLPI portant cette adresse
 *   (POST) action=account_scan|account_import|account_refresh|server_sync ; action=account_test&id=N   test de connexion d'un hébergeur (identifiants enregistrés)
 *   action=link_url&items_id=N&ref=l:ID|m:ID   URL résolue du webmail (lien externe ou local)
 * Écriture (POST, jeton CSRF en en-tête X-Glpi-Csrf-Token) :
 *   action=user_create                  création rapide d'un utilisateur
 *   action=user_addemail                ajout d'une adresse à la fiche d'un utilisateur
 *   action=link_create                  création rapide d'un lien local (items_id du serveur)
 *   action=extlink_create               création rapide d'un lien externe dynamique (associé au type Serveur mail)
 */

include('../../../inc/includes.php');

use GlpiPlugin\Mailmanager\MailAccount;
use GlpiPlugin\Mailmanager\MailObject;
use GlpiPlugin\Mailmanager\MailServer;
use GlpiPlugin\Mailmanager\Right;

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

/** Libellé lisible d'un utilisateur GLPI. */
function mm_user_label(int $id): string
{
    $user = new User();
    if ($id <= 0 || !$user->getFromDB($id)) {
        return '';
    }
    $full = trim(($user->fields['firstname'] ?? '') . ' ' . ($user->fields['realname'] ?? ''));
    return $full !== '' ? $full . ' (' . $user->fields['name'] . ')' : (string) $user->fields['name'];
}

/** Adresses d'un utilisateur : [adresse par défaut, toutes les adresses]. */
function mm_user_emails(int $id): array
{
    global $DB;
    $all     = [];
    $default = '';
    foreach ($DB->request([
        'FROM'  => 'glpi_useremails',
        'WHERE' => ['users_id' => $id],
        'ORDER' => ['is_default DESC', 'id ASC'],
    ]) as $row) {
        $all[] = $row['email'];
        if ($default === '' && $row['email'] !== '') {
            $default = $row['email'];
        }
    }
    return [$default, $all];
}

/** Messages GLPI en attente (erreurs d'un add/update), aplatis en texte. */
function mm_pop_messages(): string
{
    $out = [];
    foreach (($_SESSION['MESSAGE_AFTER_REDIRECT'] ?? []) as $messages) {
        foreach ((array) $messages as $m) {
            $out[] = trim(strip_tags(html_entity_decode((string) $m)));
        }
    }
    unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
    return implode(' ', array_filter($out));
}

function mm_json(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (
    !Session::haveRight(Right::RIGHT_MAILSERVER, READ)
    && !Session::haveRight(Right::RIGHT_MAILOBJECT, READ)
) {
    mm_json(['error' => 'forbidden'], 403);
}

global $DB;
$action = (string) ($_REQUEST['action'] ?? '');

try {
    switch ($action) {
        // --------------------------------------------------------------
        case 'account_user':
            $accountId = (int) ($_GET['accounts_id'] ?? 0);
            $table     = 'glpi_plugin_accounts_accounts';
            $uid       = 0;
            $source    = '';

            if ($accountId > 0 && $DB->tableExists($table)) {
                $row = $DB->request(['FROM' => $table, 'WHERE' => ['id' => $accountId]])->current();
                if ($row) {
                    // 1. technicien responsable, sinon utilisateur renseigné sur le compte
                    foreach (['users_id_tech', 'users_id'] as $col) {
                        if ((int) ($row[$col] ?? 0) > 0) {
                            $uid    = (int) $row[$col];
                            $source = 'account';
                            break;
                        }
                    }
                    // 2. sinon, identifiant ou nom du compte = identifiant ou adresse d'un utilisateur
                    if ($uid === 0) {
                        foreach (['login', 'name'] as $col) {
                            $val = trim((string) ($row[$col] ?? ''));
                            if ($val === '') {
                                continue;
                            }
                            $u = $DB->request([
                                'SELECT' => ['id'],
                                'FROM'   => 'glpi_users',
                                'WHERE'  => ['name' => $val, 'is_deleted' => 0],
                            ])->current();
                            if ($u) {
                                $uid    = (int) $u['id'];
                                $source = 'login';
                                break;
                            }
                            if (str_contains($val, '@')) {
                                $e = $DB->request([
                                    'SELECT' => ['users_id'],
                                    'FROM'   => 'glpi_useremails',
                                    'WHERE'  => ['email' => $val],
                                ])->current();
                                if ($e) {
                                    $uid    = (int) $e['users_id'];
                                    $source = 'email';
                                    break;
                                }
                            }
                        }
                    }
                }
            }
            mm_json(['users_id' => $uid, 'name' => mm_user_label($uid), 'source' => $source]);

        // --------------------------------------------------------------
        case 'user_info':
            $id   = (int) ($_GET['users_id'] ?? 0);
            $user = new User();
            if ($id <= 0 || !$user->getFromDB($id)) {
                mm_json(['found' => false]);
            }
            $f = $user->fields;
            [$default, $all] = mm_user_emails($id);

            $jobTitle = '';
            if ((int) ($f['usercategories_id'] ?? 0) > 0) {
                $jobTitle = (string) Dropdown::getDropdownName('glpi_usercategories', (int) $f['usercategories_id']);
            }
            $department = '';
            if ((int) ($f['groups_id'] ?? 0) > 0) {
                $department = (string) Dropdown::getDropdownName('glpi_groups', (int) $f['groups_id']);
            }
            $postal = $city = $country = '';
            if ((int) ($f['locations_id'] ?? 0) > 0) {
                $loc = $DB->request([
                    'FROM'  => 'glpi_locations',
                    'WHERE' => ['id' => (int) $f['locations_id']],
                ])->current();
                if ($loc) {
                    $postal  = (string) ($loc['postcode'] ?? '');
                    $city    = (string) ($loc['town'] ?? '');
                    $country = (string) ($loc['country'] ?? '');
                }
            }
            $display = trim(($f['firstname'] ?? '') . ' ' . ($f['realname'] ?? ''));

            mm_json([
                'found'        => true,
                'label'        => mm_user_label($id),
                'display_name' => $display,
                'email'        => $default,
                'emails'       => $all,
                'fields'       => [
                    'phone'        => (string) ($f['phone'] ?? ''),
                    'phone_mobile' => (string) ($f['mobile'] ?? ''),
                    'job_title'    => $jobTitle,
                    'department'   => $department,
                    'postal_code'  => $postal,
                    'city'         => $city,
                    'country'      => $country,
                ],
            ]);

        // --------------------------------------------------------------
        case 'user_by_email':
            $email = trim((string) ($_GET['email'] ?? ''));
            $uid   = 0;
            if ($email !== '') {
                $e = $DB->request([
                    'SELECT' => ['users_id'],
                    'FROM'   => 'glpi_useremails',
                    'WHERE'  => ['email' => $email],
                ])->current();
                if ($e) {
                    $uid = (int) $e['users_id'];
                }
            }
            mm_json(['users_id' => $uid, 'name' => mm_user_label($uid)]);

        // --------------------------------------------------------------
        case 'user_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            if (!Session::haveRight('user', CREATE)) {
                mm_json(['error' => __('Vous n\'avez pas le droit de créer des utilisateurs.', 'mailmanager')], 403);
            }
            $realname  = trim((string) ($_POST['realname'] ?? ''));
            $firstname = trim((string) ($_POST['firstname'] ?? ''));
            $email     = trim((string) ($_POST['email'] ?? ''));
            $login     = trim((string) ($_POST['login'] ?? ''));
            if ($realname === '' && $firstname === '') {
                mm_json(['error' => __('Renseignez au moins le nom ou le prénom.', 'mailmanager')], 422);
            }
            if ($login === '') {
                $login = $email !== '' && str_contains($email, '@')
                    ? strtolower(strstr($email, '@', true))
                    : strtolower(trim($firstname . '.' . $realname, '.'));
                $login = preg_replace('/[^a-z0-9._-]+/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $login) ?: $login);
            }
            if ($login === '') {
                mm_json(['error' => __('Identifiant de connexion impossible à déterminer.', 'mailmanager')], 422);
            }

            $user  = new User();
            $newId = $user->add([
                'name'        => $login,
                'realname'    => $realname,
                'firstname'   => $firstname,
                'phone'       => trim((string) ($_POST['phone'] ?? '')),
                'mobile'      => trim((string) ($_POST['mobile'] ?? '')),
                'is_active'   => 1,
                'authtype'    => Auth::DB_GLPI,
                'entities_id' => $_SESSION['glpiactive_entity'] ?? 0,
            ]);
            if (!$newId) {
                $msg = mm_pop_messages();
                mm_json(['error' => $msg !== '' ? $msg : __('Création de l\'utilisateur impossible.', 'mailmanager')], 422);
            }
            mm_pop_messages();

            if ($email !== '') {
                (new UserEmail())->add(['users_id' => $newId, 'email' => $email, 'is_default' => 1]);
                mm_pop_messages();
            }
            mm_json(['id' => (int) $newId, 'label' => mm_user_label((int) $newId)]);

        // --------------------------------------------------------------
        case 'user_addemail':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            $uid   = (int) ($_POST['users_id'] ?? 0);
            $email = trim((string) ($_POST['email'] ?? ''));
            $user  = new User();
            if ($uid <= 0 || $email === '' || !$user->getFromDB($uid) || !$user->canUpdateItem()) {
                mm_json(['error' => __('Ajout de l\'adresse impossible (droits ou données).', 'mailmanager')], 403);
            }
            [$default, $all] = mm_user_emails($uid);
            if (!in_array(strtolower($email), array_map('strtolower', $all), true)) {
                (new UserEmail())->add([
                    'users_id'   => $uid,
                    'email'      => $email,
                    'is_default' => $default === '' ? 1 : 0,
                ]);
                mm_pop_messages();
            }
            mm_json(['ok' => true]);

        // --------------------------------------------------------------
        case 'account_test':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            $accId = (int) ($_POST['id'] ?? 0);
            $acc   = new MailAccount();
            if (!$acc->getFromDB($accId) || !$acc->canViewItem()) {
                mm_json(['success' => false, 'message' => __('Hébergeur introuvable ou accès refusé.', 'mailmanager')], 403);
            }
            try {
                $provider = MailAccount::getProvider($accId);
                $provider->testConnection();
                $summary = method_exists($provider, 'diagnose') ? $provider->diagnose() : [];
                mm_json(['success' => true, 'summary' => $summary]);
            } catch (\Throwable $e) {
                mm_json(['success' => false, 'message' => $e->getMessage()]);
            }

        // --------------------------------------------------------------
        case 'account_scan':
        case 'account_import':
        case 'account_refresh':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            $accId = (int) ($_POST['id'] ?? 0);
            $acc   = new MailAccount();
            if (!$acc->getFromDB($accId) || !$acc->canUpdateItem() || !MailServer::canCreate()) {
                mm_json(['success' => false, 'message' => __('Droits insuffisants pour synchroniser cet hébergeur.', 'mailmanager')], 403);
            }
            try {
                @set_time_limit(300);
                if ($action === 'account_scan') {
                    mm_json(['success' => true, 'servers' => MailAccount::scan($accId), 'entities' => MailAccount::getEntityChoices()]);
                }
                if ($action === 'account_import') {
                    $sel = json_decode((string) ($_POST['selection'] ?? '{}'), true);
                    $r   = MailAccount::importServers($accId, is_array($sel) ? $sel : []);
                    mm_pop_messages();
                    mm_json(['success' => true, 'summary' => [sprintf('Serveurs importés : %d', $r['created']), sprintf('Ignorés : %d', $r['skipped'])], 'errors' => $r['errors']]);
                }
                $r = MailAccount::refreshServers($accId);
                mm_pop_messages();
                mm_json(['success' => true, 'summary' => [sprintf('Serveurs mis à jour : %d', $r['updated'])], 'errors' => $r['errors']]);
            } catch (\Throwable $e) {
                mm_json(['success' => false, 'message' => $e->getMessage()]);
            }

        // --------------------------------------------------------------
        case 'server_sync':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            $srv = new MailServer();
            if (!$srv->getFromDB((int) ($_POST['id'] ?? 0)) || !$srv->canUpdateItem() || (int) $srv->fields['mailaccounts_id'] <= 0) {
                mm_json(['success' => false, 'message' => __('Serveur non synchronisable ou droits insuffisants.', 'mailmanager')], 403);
            }
            try {
                $provider = MailAccount::getProvider((int) $srv->fields['mailaccounts_id']);
                $srv->syncFromProvider($provider->getServerDetails((string) $srv->fields['provider_ref']));
                mm_pop_messages();
                mm_json(['success' => true, 'summary' => ['Serveur synchronisé.']]);
            } catch (\Throwable $e) {
                mm_json(['success' => false, 'message' => $e->getMessage()]);
            }

        // --------------------------------------------------------------
        case 'link_url':
            $srv = new MailServer();
            $url = '';
            if ($srv->getFromDB((int) ($_GET['items_id'] ?? 0))) {
                $url = $srv->resolveWebmailRef((string) ($_GET['ref'] ?? ''));
            }
            mm_json(['url' => $url]);

        // --------------------------------------------------------------
        case 'link_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            $srv = new MailServer();
            if (!ManualLink::canCreate() || !$srv->getFromDB((int) ($_POST['items_id'] ?? 0)) || !$srv->canUpdateItem()) {
                mm_json(['error' => __('Vous n\'avez pas le droit de créer ce lien.', 'mailmanager')], 403);
            }
            $name = trim((string) ($_POST['name'] ?? ''));
            $href = trim((string) ($_POST['link'] ?? ''));
            if ($name === '' || $href === '') {
                mm_json(['error' => __('Le nom et le lien sont obligatoires.', 'mailmanager')], 422);
            }
            $ml    = new ManualLink();
            $newId = $ml->add([
                'name'        => $name,
                'url'         => $href,
                'open_window' => 1,
                'itemtype'    => MailServer::class,
                'items_id'    => $srv->getID(),
            ]);
            if (!$newId) {
                $msg = mm_pop_messages();
                mm_json(['error' => $msg !== '' ? $msg : __('Création du lien impossible.', 'mailmanager')], 422);
            }
            mm_pop_messages();
            mm_json(['id' => (int) $newId, 'ref' => 'm:' . $newId, 'name' => $name]);

        // --------------------------------------------------------------
        case 'extlink_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                mm_json(['error' => 'POST required'], 405);
            }
            if (!Link::canCreate()) {
                mm_json(['error' => __('Vous n\'avez pas le droit de créer des liens externes.', 'mailmanager')], 403);
            }
            $name = trim((string) ($_POST['name'] ?? ''));
            $href = trim((string) ($_POST['link'] ?? ''));
            if ($name === '' || $href === '') {
                mm_json(['error' => __('Le nom et le lien sont obligatoires.', 'mailmanager')], 422);
            }
            $linkObj = new Link();
            $newId   = $linkObj->add([
                'name'        => $name,
                'link'        => $href,
                'data'        => '',
                'open_window' => 1,
                'entities_id' => $_SESSION['glpiactive_entity'] ?? 0,
                'is_recursive' => 1,
            ]);
            if (!$newId) {
                $msg = mm_pop_messages();
                mm_json(['error' => $msg !== '' ? $msg : __('Création du lien impossible.', 'mailmanager')], 422);
            }
            mm_pop_messages();
            (new Link_Itemtype())->add(['links_id' => $newId, 'itemtype' => MailServer::class]);
            mm_pop_messages();
            mm_json(['id' => (int) $newId, 'name' => $name]);

        // --------------------------------------------------------------
        default:
            mm_json(['error' => 'unknown action'], 400);
    }
} catch (\Throwable $e) {
    mm_json(['error' => $e->getMessage()], 500);
}
