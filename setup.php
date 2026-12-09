<?php

/**
 * MailManager — Plugin GLPI 11 de gestion des boîtes mail et serveurs mail
 */

define('PLUGIN_MAILMANAGER_VERSION', '0.5.0');
define('PLUGIN_MAILMANAGER_MIN_GLPI', '11.0.0');
define('PLUGIN_MAILMANAGER_MAX_GLPI', '12.0.0');

use Glpi\Plugin\Hooks;
use GlpiPlugin\Mailmanager\MailAccount;
use GlpiPlugin\Mailmanager\MailServer;
use GlpiPlugin\Mailmanager\MailObject;
use GlpiPlugin\Mailmanager\Menu;
use GlpiPlugin\Mailmanager\Right;

function plugin_init_mailmanager(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['mailmanager'] = true;

    if (!Session::getLoginUserID()) {
        return;
    }

    // Menu principal « Mail Manager » : nouveau secteur, entrées déclarées dans Menu::getMenuContent.
    // La valeur doit être une liste de classes (tableau) pour que GLPI crée le secteur.
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['mailmanager'] = [
        Menu::MENU_SECTOR => [Menu::class],
    ];

    // Placement du menu « Gestion Mails » juste après « Gestion » (et les éventuels « Gestion … »)
    $PLUGIN_HOOKS[Hooks::REDEFINE_MENUS]['mailmanager'] = 'plugin_mailmanager_redefine_menus';

    // Actions massives
    $PLUGIN_HOOKS[Hooks::USE_MASSIVE_ACTION]['mailmanager'] = 1;

    // Enregistrement des classes
    // link_types : le serveur mail devient disponible dans les liens externes (Configuration > Liens externes)
    Plugin::registerClass(MailServer::class, ['dropdown_itemtypes' => true, 'link_types' => true]);
    Plugin::registerClass(MailObject::class, ['dropdown_itemtypes' => true]);
    Plugin::registerClass(MailAccount::class, ['dropdown_itemtypes' => true]);

    // Alias compatibilité MassiveAction GLPI 11
    if (!class_exists('PluginMailmanagerMailServer', false)) {
        class_alias(MailServer::class, 'PluginMailmanagerMailServer');
    }
    if (!class_exists('PluginMailmanagerMailObject', false)) {
        class_alias(MailObject::class, 'PluginMailmanagerMailObject');
    }

    // Onglet "Mail" dans les profils
    Plugin::registerClass(Right::class, ['addtabon' => 'Profile']);

    // Initialiser les droits dans la session courante
    Right::initProfile();

    // Page de configuration
    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['mailmanager'] = 'front/config.php';

    // JS des formulaires, chargé par GLPI dans l'en-tête de la page (comme dnsmanager)
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($uri, 'mailmanager/front/mailobject.form.php') !== false) {
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['mailmanager'][] = 'public/help.fix.js';
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['mailmanager'][] = 'public/mailobject.form.js';
    }
    if (strpos($uri, 'mailmanager/front/mailaccount.form.php') !== false) {
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['mailmanager'][] = 'public/help.fix.js';
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['mailmanager'][] = 'public/mailaccount.form.js';
    }
    if (strpos($uri, 'mailmanager/front/mailserver.form.php') !== false) {
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['mailmanager'][] = 'public/help.fix.js';
        $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['mailmanager'][] = 'public/mailserver.form.js';
    }
}

/**
 * Place le menu principal du plugin juste sous le dernier menu « Gestion … » (menu natif
 * « Gestion » + menus d'autres plugins dont le titre commence par « Gestion »).
 * Crochet REDEFINE_MENUS de GLPI : appelé à l'affichage du menu, sur le menu déjà construit
 * (même après une régénération du menu par GLPI) ; c'est le seul moyen d'en changer l'ordre.
 */
function plugin_mailmanager_redefine_menus($menu)
{
    $key = Menu::MENU_SECTOR;
    if (!is_array($menu) || !isset($menu[$key])) {
        return $menu;
    }

    $last = null;
    foreach ($menu as $k => $entry) {
        if ($k === $key) {
            continue;
        }
        $title = mb_strtolower(trim((string) ($entry['title'] ?? '')));
        if ($k === 'management' || str_starts_with($title, 'gestion')) {
            $last = $k;
        }
    }
    if ($last === null) {
        return $menu;
    }

    $mine = $menu[$key];
    unset($menu[$key]);

    $ordered = [];
    foreach ($menu as $k => $entry) {
        $ordered[$k] = $entry;
        if ($k === $last) {
            $ordered[$key] = $mine;
        }
    }
    return $ordered;
}

function plugin_version_mailmanager(): array
{
    return [
        'name'         => 'Hébergeurs Mails',
        'version'      => PLUGIN_MAILMANAGER_VERSION,
        'author'       => 'L. Berthaud, Claude (Anthropic)',
        'license'      => 'GPL v2+',
        'homepage'     => 'https://github.com/belu33fr/mailmanager',
        'bugtracker'   => 'https://github.com/belu33fr/mailmanager/issues',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_MAILMANAGER_MIN_GLPI,
                'max' => PLUGIN_MAILMANAGER_MAX_GLPI,
            ],
            'php'  => [
                'min'  => '8.1',
                'exts' => ['openssl', 'json'],
            ],
        ],
    ];
}

function plugin_mailmanager_check_prerequisites(): bool
{
    if (!extension_loaded('openssl')) {
        echo "Extension PHP openssl requise.<br/>";
        return false;
    }
    return true;
}

function plugin_mailmanager_check_config(): bool
{
    return true;
}
