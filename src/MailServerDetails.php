<?php

namespace GlpiPlugin\Mailmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;

/**
 * Onglets natifs de la fiche Serveur mail : Sécurité, Capacités, Facturation.
 * Valeurs alimentées par la synchronisation avec l'hébergeur, modifiables pour un serveur saisi à la main.
 */
class MailServerDetails extends CommonGLPI
{
    private const TABS = [
        1 => ['Sécurité', 'ti ti-shield-lock', 'security'],
        2 => ['Capacités', 'ti ti-gauge', 'capacity'],
        3 => ['Facturation', 'ti ti-receipt', 'billing'],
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
        TemplateRenderer::getInstance()->display(
            '@mailmanager/mailserver.tab_' . self::TABS[(int) $tabnum][2] . '.html.twig',
            [
                'item'     => $item,
                'canedit'  => $item->canUpdateItem(),
                'form_url' => MailServer::getFormURL(),
            ]
        );
        return true;
    }
}
