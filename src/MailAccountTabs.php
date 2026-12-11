<?php

namespace GlpiPlugin\Mailmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;

/**
 * Onglets natifs de la fiche d'un hébergeur : Gestion (fournisseur, serveurs à importer), Valeurs par défaut et Authentification
 * (clé, endpoint, identifiants). Chaque onglet est un formulaire à part entière, avec son
 * propre bouton Enregistrer ; ils n'existent que pour un hébergeur déjà créé.
 */
class MailAccountTabs extends CommonGLPI
{
    private const TEMPLATES = [
        1 => 'gestion',
        2 => 'defaults',
        3 => 'auth',
    ];

    public static function getTypeName($nb = 0): string
    {
        return __('Hébergeur', 'mailmanager');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof MailAccount) || $item->isNewItem()) {
            return '';
        }
        return [
            1 => __('Gestion', 'mailmanager'),
            2 => __('Valeurs par défaut', 'mailmanager'),
            3 => __('Authentification', 'mailmanager'),
        ];
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!($item instanceof MailAccount) || !isset(self::TEMPLATES[(int) $tabnum])) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@mailmanager/mailaccount.tab.' . self::TEMPLATES[(int) $tabnum] . '.html.twig',
            $item->getTemplateVars()
        );
        return true;
    }
}
