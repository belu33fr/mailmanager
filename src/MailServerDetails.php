<?php

namespace GlpiPlugin\Mailmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;

/**
 * Onglets natifs de la fiche Serveur mail : Sécurité, Capacités (lecture seule sauf droit dédié), Facturation, Contacts, Antispam.
 * Valeurs alimentées par la synchronisation avec l'hébergeur, modifiables pour un serveur saisi à la main.
 */
class MailServerDetails extends CommonGLPI
{
    private const TABS = [
        1 => ['Sécurité', 'ti ti-shield-lock', 'security'],
        2 => ['Capacités', 'ti ti-gauge', 'capacity'],
        3 => ['Facturation', 'ti ti-receipt', 'billing'],
        4 => ['Contacts', 'ti ti-address-book', 'contacts'],
        5 => ['Antispam / antivirus', 'ti ti-bug', 'spam'],
    ];

    public static function getTypeName($nb = 0): string
    {
        return __('Serveur mail', 'mailmanager');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof MailServer) || $item->isNewItem()) {
            return '';
        }
        $tabs = [];
        foreach (self::TABS as $num => [$label, $icon]) {
            $tabs[$num] = self::createTabEntry(__($label, 'mailmanager'), 0, null, $icon);
        }
        return $tabs;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!($item instanceof MailServer) || !isset(self::TABS[(int) $tabnum])) {
            return false;
        }
        global $DB;
        $canedit = $item->canUpdateItem();
        // Capacités : lecture seule, sauf si le profil a « Modifier » sur ce droit dédié
        if ((int) $tabnum === 2) {
            $canedit = $canedit && Session::haveRight(Right::RIGHT_MAILSERVER_CAPACITY, UPDATE);
        }
        $accountsClass = class_exists('\\GlpiPlugin\\Accounts\\Account') ? '\\GlpiPlugin\\Accounts\\Account' : null;
        $typeId = Config::getSupplierAccountTypeId();
        TemplateRenderer::getInstance()->display(
            '@mailmanager/mailserver.tab_' . self::TABS[(int) $tabnum][2] . '.html.twig',
            [
                'item'     => $item,
                'canedit'  => $canedit,
                'form_url' => MailServer::getFormURL(),
                'accounts_class' => $accountsClass,
                'hashes_class'   => class_exists('\\GlpiPlugin\\Accounts\\Hash') ? '\\GlpiPlugin\\Accounts\\Hash' : null,
                'accounts_type_condition' => $typeId > 0 ? ['plugin_accounts_accounttypes_id' => $typeId] : [],
            ]
        );
        return true;
    }
}
