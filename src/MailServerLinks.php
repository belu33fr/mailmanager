<?php

namespace GlpiPlugin\Mailmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;

/**
 * Onglet « Liens » du serveur mail : liens externes (automatiques, selon le type) et liens locaux
 * (propres au serveur), avec ajout, modification et suppression des liens locaux selon les droits.
 */
class MailServerLinks extends CommonGLPI
{
    public static function getTypeName($nb = 0): string
    {
        return _n('Lien', 'Liens', $nb, 'mailmanager');
    }

    /** @return array{manual: array, external: array} */
    private static function collect(MailServer $item): array
    {
        $manual = [];
        if (\ManualLink::canView()) {
            $ml = new \ManualLink();
            foreach (\ManualLink::getForItem($item) as $row) {
                $ml->getFromResultSet($row);
                $manual[] = [
                    'id'         => (int) $row['id'],
                    'name'       => (string) $row['name'],
                    'html'       => '<a href="' . htmlescape((string) $row['url']) . '" target="'
                                    . ((int) ($row['open_window'] ?? 1) === 1 ? '_blank' : '_self') . '">'
                                    . htmlescape(($row['name'] !== '' ? $row['name'] : $row['url']) . ' : ' . $row['url'])
                                    . '</a>',
                    'comment'    => (string) ($row['comment'] ?? ''),
                    'can_edit'   => $ml->canUpdateItem(),
                    'can_delete' => $ml->canPurgeItem(),
                    'edit_url'   => \ManualLink::getFormURLWithID((int) $row['id']),
                ];
            }
        }
        $external = [];
        if (\Link::canView()) {
            foreach (\Link::getLinksDataForItem($item) as $data) {
                foreach (\Link::getAllLinksFor($item, $data) as $url) {
                    // getAllLinksFor() renvoie déjà un lien <a> HTML correctement échappé par GLPI
                    $lnk = new \Link();
                    $lid = (int) ($data['id'] ?? 0);
                    $canPurge = $lid > 0 && $lnk->getFromDB($lid) && $lnk->can($lid, PURGE);
                    $canEdit  = $lid > 0 && $lnk->can($lid, UPDATE);
                    $external[] = [
                        'html'       => (string) $url,
                        'id'         => $lid,
                        'can_delete' => $canPurge,
                        'edit_url'   => $canEdit ? \Link::getFormURLWithID($lid) : '',
                    ];
                }
            }
        }
        return ['manual' => $manual, 'external' => $external];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof MailServer) || $item->isNewItem()) {
            return '';
        }
        $count = 0;
        if ($_SESSION['glpishow_count_on_tabs'] ?? false) {
            $data  = self::collect($item);
            $count = count($data['manual']) + count($data['external']);
        }
        return self::createTabEntry(__('Liens', 'mailmanager'), $count, null, 'ti ti-link');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0): bool
    {
        if (!($item instanceof MailServer)) {
            return false;
        }
        $data = self::collect($item);
        TemplateRenderer::getInstance()->display('@mailmanager/mailserver.links.html.twig', $data + [
            'can_add'   => \ManualLink::canCreate() && $item->canUpdateItem(),
            'add_url'   => \ManualLink::getFormURL() . '?itemtype=' . urlencode($item::getType()) . '&items_id=' . (int) $item->getID(),
            'form_url'  => \ManualLink::getFormURL(),
            'ajax_url'  => \Plugin::getWebDir('mailmanager') . '/ajax/mailmanager.php',
            'can_add_ext' => \Link::canCreate(),
            'item_id'   => (int) $item->getID(),
            'link_form_url' => \Link::getFormURL(),
        ]);
        return true;
    }
}
