<?php

namespace GlpiPlugin\Mailmanager;

use CommonDBTM;
use CommonGLPI;
use Html;
use Plugin;
use Session;

class MailServer extends CommonDBTM
{
    public static $rightname = Right::RIGHT_MAILSERVER;
    public $dohistory         = true;
    public $recursive         = true;

    // Types de serveurs disponibles
    const TYPES = [
        'standard' => 'Standard (POP, IMAP, SMTP)',
        'exchange' => 'Exchange',
        'ms365'    => 'MS365',
    ];


    // Types de chiffrement disponibles
    const ENCRYPTIONS = [
        'none'     => 'Aucun',
        'ssl'      => 'SSL',
        'tls'      => 'TLS',
        'ssl_tls'  => 'SSL/TLS',
        'starttls' => 'STARTTLS',
    ];

    // Ports par défaut selon type + chiffrement
    const DEFAULT_PORTS = [
        'pop3'  => ['none' => 110, 'ssl' => 995, 'tls' => 995, 'ssl_tls' => 995, 'starttls' => 110],
        'imap'  => ['none' => 143, 'ssl' => 993, 'tls' => 993, 'ssl_tls' => 993, 'starttls' => 143],
        'smtp'  => ['none' => 25,  'ssl' => 465, 'tls' => 587, 'ssl_tls' => 465, 'starttls' => 587],
    ];

    // Types pour lesquels "Password In=Out" est pertinent
    const TYPES_WITH_PASSWORD_IN_OUT = ['standard'];

    public function maybeRecursive(): bool { return true; }
    public function isEntityAssign(): bool  { return true; }
    public function canRecurs(): bool       { return Session::haveRight(self::$rightname, CREATE); }

    public static function getTypeName($nb = 0): string
    {
        return _n('Serveur mail', 'Serveurs mail', $nb, 'mailmanager');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_mailmanager_mailservers';
    }

    public static function getIcon(): string
    {
        return 'ti ti-server';
    }

    public static function getFormURL($full = true): string
    {
        return Plugin::getWebDir('mailmanager', $full) . '/front/mailserver.form.php';
    }

    public static function getFormURLWithID($id = 0, $full = true): string
    {
        return self::getFormURL($full) . '?id=' . (int)$id;
    }

    public static function getSearchURL($full = true): string
    {
        return Plugin::getWebDir('mailmanager', $full) . '/front/mailserver.php';
    }

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(MailServerTab::class, $ong, $options);
        $this->addStandardTab(MailServerDetails::class, $ong, $options);
        $this->addStandardTab(MailServerLinks::class, $ong, $options);
        $this->addStandardTab('Log', $ong, $options);
        return $ong;
    }

    // ------------------------------------------------------------------
    // Formulaire GLPI 11 (Twig)
    // ------------------------------------------------------------------

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $accountsClass = class_exists('\GlpiPlugin\Accounts\Account')
            ? '\GlpiPlugin\Accounts\Account'
            : null;

        \Glpi\Application\View\TemplateRenderer::getInstance()->display(
            '@mailmanager/mailserver.form.html.twig',
            [
                'item'           => $this,
                'params'         => $options,
                'server_types'   => self::TYPES,
                'encryptions'    => self::ENCRYPTIONS,
                'default_ports'  => json_encode(self::DEFAULT_PORTS),
                'password_in_out_types' => self::TYPES_WITH_PASSWORD_IN_OUT,
                'accounts_class' => $accountsClass,
                'webdir'         => Plugin::getWebDir('mailmanager'),
                'ajax_url'       => Plugin::getWebDir('mailmanager') . '/ajax/mailmanager.php',
                'webmail'        => $this->getWebmailUi(),
                'canedit'        => $this->canUpdateItem(),
                'field_order'    => ['name'],
            ]
        );

        return true;
    }

    // ------------------------------------------------------------------
    // Options de recherche
    // ------------------------------------------------------------------

    public function rawSearchOptions(): array
    {
        $tab = [];

        $tab[] = ['id' => 'common', 'name' => self::getTypeName(2)];

        $tab[] = [
            'id'            => 1,
            'table'         => self::getTable(),
            'field'         => 'name',
            'name'          => __('Nom', 'mailmanager'),
            'datatype'      => 'itemlink',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 2,
            'table'    => self::getTable(),
            'field'    => 'id',
            'name'     => __('ID'),
            'datatype' => 'number',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 10,
            'table'    => self::getTable(),
            'field'    => 'server_type',
            'name'     => __('Type', 'mailmanager'),
            'datatype' => 'string',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id'       => 11,
            'table'    => self::getTable(),
            'field'    => 'fqdn',
            'name'     => __('FQDN', 'mailmanager'),
            'datatype' => 'string',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 12,
            'table'    => self::getTable(),
            'field'    => 'port',
            'name'     => __('Port', 'mailmanager'),
            'datatype' => 'number',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id'       => 13,
            'table'    => self::getTable(),
            'field'    => 'encryption',
            'name'     => __('Chiffrement', 'mailmanager'),
            'datatype' => 'string',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id'       => 14,
            'table'    => self::getTable(),
            'field'    => 'is_active',
            'name'     => __('Activé', 'mailmanager'),
            'datatype' => 'bool',
            'massiveaction' => true,
        ];

        $tab[] = [
            'id'            => 15,
            'table'         => 'glpi_states',
            'field'         => 'name',
            'name'          => __('État'),
            'datatype'      => 'dropdown',
            'massiveaction' => true,
            'joinparams'    => ['jointype' => 'field', 'linkfield' => 'states_id'],
        ];

        $tab[] = [
            'id'            => 16,
            'table'         => 'glpi_groups',
            'field'         => 'name',
            'name'          => __('Groupe'),
            'datatype'      => 'dropdown',
            'massiveaction' => true,
            'joinparams'    => ['jointype' => 'field', 'linkfield' => 'groups_id'],
        ];

        $tab[] = [
            'id'       => 17,
            'table'    => self::getTable(),
            'field'    => 'comment',
            'name'     => __('Commentaire', 'mailmanager'),
            'datatype' => 'text',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'            => 18,
            'table'         => 'glpi_users',
            'field'         => 'name',
            'name'          => __('Contact technique', 'mailmanager'),
            'datatype'      => 'dropdown',
            'right'         => 'all',
            'massiveaction' => true,
            'joinparams'    => ['jointype' => 'field', 'linkfield' => 'users_id_tech'],
        ];

        $tab[] = [
            'id'            => 19,
            'table'         => MailAccount::getTable(),
            'field'         => 'name',
            'name'          => MailAccount::getTypeName(1),
            'datatype'      => 'dropdown',
            'massiveaction' => false,
            'joinparams'    => ['jointype' => 'field', 'linkfield' => 'mailaccounts_id'],
        ];
        $tab[] = [
            'id'            => 80,
            'table'         => 'glpi_entities',
            'field'         => 'completename',
            'name'          => __('Entité'),
            'datatype'      => 'dropdown',
            'massiveaction' => false,
        ];

        return $tab;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** URL résolue d'un lien externe (dynamique) pour ce serveur (champs du serveur utilisables dans le lien). */
    public function resolveLinkUrl(int $linkId): string
    {
        if ($linkId <= 0 || $this->isNewItem()) {
            return '';
        }
        $link = new \Link();
        if (!$link->getFromDB($linkId)) {
            return '';
        }
        $urls  = \Link::generateLinkContents($link->fields['link'], $this, true);
        $first = is_array($urls) ? reset($urls) : $urls;
        return is_string($first) ? trim($first) : '';
    }

    /** URL d'un lien local (ManualLink) rattaché à ce serveur. */
    public function resolveManualLinkUrl(int $id): string
    {
        if ($id <= 0 || $this->isNewItem()) {
            return '';
        }
        $ml = new \ManualLink();
        if (!$ml->getFromDB($id) || $ml->fields['itemtype'] !== self::class || (int) $ml->fields['items_id'] !== (int) $this->getID()) {
            return '';
        }
        return (string) ($ml->fields['url'] ?? '');
    }

    /** Référence « l:ID » (lien dynamique) ou « m:ID » (lien local) -> URL. */
    public function resolveWebmailRef(string $ref): string
    {
        if (preg_match('/^([lm]):(\d+)$/', $ref, $m)) {
            return $m[1] === 'l' ? $this->resolveLinkUrl((int) $m[2]) : $this->resolveManualLinkUrl((int) $m[2]);
        }
        return '';
    }

    /** Traduit la valeur « webmail_ref » du formulaire vers les deux colonnes. */
    private function applyWebmailRef(array $input): array
    {
        if (array_key_exists('webmail_ref', $input)) {
            $ref = (string) $input['webmail_ref'];
            unset($input['webmail_ref']);
            $input['links_id_webmail']       = 0;
            $input['manuallinks_id_webmail'] = 0;
            if (preg_match('/^([lm]):(\d+)$/', $ref, $m)) {
                $input[$m[1] === 'l' ? 'links_id_webmail' : 'manuallinks_id_webmail'] = (int) $m[2];
            }
        }
        return $input;
    }

    /**
     * Données du champ « Webmail » : liens externes associés au type Serveur mail et URL résolue.
     */
    public function getWebmailUi(): array
    {
        global $DB;
        $tied = [];
        foreach ($DB->request([
            'SELECT' => ['links_id'],
            'FROM'   => 'glpi_links_itemtypes',
            'WHERE'  => ['itemtype' => self::class],
        ]) as $r) {
            $tied[] = (int) $r['links_id'];
        }
        $current = (int) ($this->fields['links_id_webmail'] ?? 0);
        $curMan  = (int) ($this->fields['manuallinks_id_webmail'] ?? 0);

        // Liens proposés : ceux associés au type Serveur mail (tous les liens s'il n'y en a aucun)
        $where = getEntitiesRestrictCriteria('glpi_links', '', '', true);
        if ($tied) {
            $ids = $tied;
            if ($current > 0) {
                $ids[] = $current;
            }
            $where = ['OR' => [['id' => $ids] + $where, ['id' => $current ?: 0]]];
        }
        $links = [];
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_links', 'WHERE' => $where ?: [new \Glpi\DBAL\QueryExpression('1')], 'ORDER' => 'name']) as $r) {
            $links[] = ['id' => (int) $r['id'], 'name' => (string) $r['name']];
        }

        // Autocomplétion (Ctrl+Espace) dans la saisie du lien : balises GLPI + champs du serveur
        $tags = ['ID', 'LOGIN', 'NAME', 'SERIAL', 'OTHERSERIAL', 'LOCATIONID', 'DOMAIN', 'NETWORK', 'USER',
            'REALNAME', 'FIRSTNAME', 'MODEL', 'GROUP', 'LOCATION'];
        $completions = [];
        foreach ($tags as $tag) {
            $completions[] = ['name' => $tag, 'type' => 'Variable'];
        }
        foreach ($DB->listFields(self::getTable()) as $f) {
            $completions[] = ['name' => 'item.' . $f['Field'], 'type' => 'Variable'];
        }

        $manual = [];
        if (!$this->isNewItem()) {
            foreach (\ManualLink::getForItem($this) as $row) {
                $manual[] = ['id' => (int) $row['id'], 'name' => (string) ($row['name'] ?: $row['url'])];
            }
        }
        $ref = $curMan > 0 ? 'm:' . $curMan : ($current > 0 ? 'l:' . $current : '');

        return [
            'links'       => $links,
            'manual'      => $manual,
            'ref'         => $ref,
            'url'         => $this->resolveWebmailRef($ref),
            'can_create'  => !$this->isNewItem() && \ManualLink::canCreate() && $this->canUpdateItem(),
            'item_id'     => (int) ($this->fields['id'] ?? 0),
            'completions' => $completions,
        ];
    }

    public static function getTypeLabel(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    public static function getEncryptionLabel(string $enc): string
    {
        return self::ENCRYPTIONS[$enc] ?? $enc;
    }

    /**
     * Retourne tous les serveurs actifs accessibles depuis l'entité courante.
     */
    public static function getActiveServers(): array
    {
        global $DB;
        $servers = [];
        foreach ($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['is_active' => 1],
            'ORDER' => 'name ASC',
        ]) as $row) {
            $servers[] = $row;
        }
        return $servers;
    }

    // ------------------------------------------------------------------
    // Validation — le contact technique est obligatoire
    // ------------------------------------------------------------------

    public function prepareInputForAdd($input)
    {
        $input = parent::prepareInputForAdd($input);
        if ($input === false) {
            return false;
        }
        if ((int) ($input['users_id_tech'] ?? 0) <= 0) {
            return $this->refuseMissingTechContact();
        }
        $input = $this->applyWebmailRef($input);
        return $this->forceSharedIdentity($input);
    }

    public function prepareInputForUpdate($input)
    {
        $input = parent::prepareInputForUpdate($input);
        if ($input === false) {
            return false;
        }
        $input = $this->applyWebmailRef($input);
        // Mise à jour partielle (action de masse, etc.) : on ne contrôle que si le champ est envoyé
        if (array_key_exists('users_id_tech', $input) && (int) $input['users_id_tech'] <= 0) {
            return $this->refuseMissingTechContact();
        }
        // L'onglet Organisation peut ne changer que les domaines : post_updateItem ne serait alors
        // pas appelé par GLPI (aucun champ modifié) ; on synchronise donc ici.
        if (isset($_POST['_linked_domains_defined']) && (int) ($input['id'] ?? 0) > 0) {
            $this->saveDomainLinks((int) $input['id']);
        }
        if (isset($_POST['_protocols_defined']) && (int) ($input['id'] ?? 0) > 0) {
            $rows = json_decode((string) ($_POST['_protocols_json'] ?? '[]'), true);
            $type = (string) ($input['server_type'] ?? $this->fields['server_type'] ?? 'standard');
            MailServerProtocol::syncForServer((int) $input['id'], is_array($rows) ? $rows : [], $type);
        } elseif (isset($input['server_type']) && (int) ($input['id'] ?? 0) > 0) {
            MailServerProtocol::pruneForType((int) $input['id'], (string) $input['server_type']);
        }
        return $this->forceSharedIdentity($input);
    }

    /**
     * Exchange et MS365 n'ont qu'une identité pour la réception et l'envoi :
     * « mot de passe identique entrée/sortie » est toujours vrai (valeur non modifiable).
     */
    private function forceSharedIdentity(array $input): array
    {
        $type = $input['server_type'] ?? ($this->fields['server_type'] ?? '');
        if (in_array($type, ['exchange', 'ms365'], true)) {
            $input['password_in_out'] = 1;
        }
        return $input;
    }

    private function refuseMissingTechContact(): bool
    {
        Session::addMessageAfterRedirect(
            __('Le contact technique est obligatoire.', 'mailmanager'),
            false,
            ERROR
        );
        return false;
    }

    // ------------------------------------------------------------------
    // Sauvegarde — liaison domaines
    // ------------------------------------------------------------------

    public function post_addItem()
    {
        $this->saveDomainLinks((int)$this->fields['id']);
    }

    /**
     * Applique les détails fournis par l'hébergeur (voir MailProviderInterface::getServerDetails).
     * Le nom GLPI n'est repris que s'il est vide ; le reste est la référence de l'hébergeur.
     */
    public function syncFromProvider(array $d): bool
    {
        $sec = $d['security'] ?? [];
        $cap = $d['capacity'] ?? [];
        $in  = ['id' => (int) $this->fields['id']];

        $in['tech_name']     = (string) ($d['tech_name'] ?? '');
        $in['provider_name'] = (string) ($d['name'] ?? '');
        if (trim((string) $this->fields['name']) === '' && $in['provider_name'] !== '') {
            $in['name'] = $in['provider_name'];
        }
        if (!empty($d['fqdn'])) {
            $in['fqdn'] = (string) $d['fqdn'];
        }

        $in['sec_complexity']        = !empty($sec['complexity']) ? 1 : 0;
        $in['sec_min_length']        = (int) ($sec['min_length'] ?? 0);
        $in['sec_max_length']        = (int) ($sec['max_length'] ?? 0);
        $in['sec_max_age']           = (int) ($sec['max_age'] ?? 0);
        $in['sec_min_age']           = (int) ($sec['min_age'] ?? 0);
        $in['sec_lockout_threshold'] = (int) ($sec['lockout_threshold'] ?? 0);
        $in['sec_lockout_duration']  = (int) ($sec['lockout_duration'] ?? 0);
        if (!empty($sec['last_update']) && strtotime((string) $sec['last_update'])) {
            $in['sec_last_update'] = date('Y-m-d H:i:s', strtotime((string) $sec['last_update']));
        }

        $in['cap_offer'] = (string) ($d['offer'] ?? '');
        foreach (['mailbox', 'redirect', 'mailinglist', 'responder'] as $k) {
            $in['cap_' . $k . '_max']  = (int) ($cap[$k][0] ?? 0);
            $in['cap_' . $k . '_used'] = (int) ($cap[$k][1] ?? 0);
        }

        if (!empty($d['expiration'])) {
            $in['bill_renewal_date'] = (string) $d['expiration'];
        }

        $in['provider_state']     = (string) ($d['state'] ?? '');
        $in['provider_iam_state'] = (string) ($d['iam_state'] ?? '');
        $spam = $d['spam'] ?? [];
        foreach (['check_dkim', 'check_spf', 'delete_spam', 'delete_virus', 'put_in_junk', 'tag_spam', 'tag_virus'] as $k) {
            $in['spam_' . $k] = !empty($spam[$k]) ? 1 : 0;
        }

        // Contacts et empreinte : uniquement s'ils ne sont pas déjà renseignés sur le serveur
        $acc = new MailAccount();
        if ((int) $this->fields['mailaccounts_id'] > 0 && $acc->getFromDB((int) $this->fields['mailaccounts_id'])) {
            $entity = (int) $this->fields['entities_id'];
            foreach (['admin' => 'acc_admin_id', 'tech' => 'acc_tech_id', 'billing' => 'acc_fin_id'] as $k => $col) {
                if ((int) $this->fields[$col] > 0) {
                    continue;
                }
                $id = $acc->resolveContactAccount((string) ($d['contacts'][$k] ?? ''), $entity);
                if ($id <= 0) {
                    $id = (int) $acc->fields[$col]; // valeur par défaut de la fiche hébergeur
                }
                if ($id > 0) {
                    $in[$col] = $id;
                }
            }
            if ((int) $this->fields['hashes_id'] <= 0) {
                $h = $acc->resolveHashId($entity);
                if ($h > 0) {
                    $in['hashes_id'] = $h;
                }
            }
        }

        $in['provider_raw'] = json_encode($d['raw'] ?? [], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $in['last_sync_at'] = date('Y-m-d H:i:s');

        $ok = $this->update($in);

        // Webmail : lien dynamique déjà choisi => rien ; sinon lien local depuis l'URL de l'hébergeur
        $url = trim((string) ($d['weburl'] ?? ''));
        if ($url !== '' && (int) $this->fields['links_id_webmail'] <= 0 && (int) $this->fields['manuallinks_id_webmail'] <= 0) {
            $this->getFromDB((int) $this->fields['id']);
            $mlId = 0;
            foreach (\ManualLink::getForItem($this) as $row) {
                if (rtrim((string) $row['url'], '/') === rtrim($url, '/')) {
                    $mlId = (int) $row['id'];
                    break;
                }
            }
            if ($mlId <= 0) {
                $ml = new \ManualLink();
                $mlId = (int) $ml->add([
                    'name' => 'Webmail', 'url' => $url, 'open_window' => 1,
                    'itemtype' => self::class, 'items_id' => (int) $this->fields['id'],
                ]);
            }
            if ($mlId > 0) {
                $this->update(['id' => (int) $this->fields['id'], 'webmail_ref' => 'm:' . $mlId]);
            }
        }

        // Domaines : rattache ceux que GLPI connaît
        $ids = [];
        global $DB;
        foreach ($d['domains'] ?? [] as $name) {
            $row = $DB->request(['FROM' => 'glpi_domains', 'WHERE' => ['name' => strtolower((string) $name), 'is_deleted' => 0], 'LIMIT' => 1])->current();
            if ($row) {
                $ids[] = (int) $row['id'];
            }
        }
        if ($ids) {
            MailServerDomain::syncForServer((int) $this->fields['id'], array_values(array_unique(array_merge(
                MailServerDomain::getDomainsForServer((int) $this->fields['id']),
                $ids
            ))));
        }
        return (bool) $ok;
    }

    public function post_purgeItem()
    {
        MailServerProtocol::deleteAllForServer((int) $this->fields['id']);
        MailServerDomain::syncForServer((int) $this->fields['id'], []);
    }

    private function saveDomainLinks(int $serverId): void
    {
        // Le formulaire envoie toujours _linked_domains_defined : permet de vider la liste
        if (!isset($_POST['linked_domains_ids']) && !isset($_POST['_linked_domains_defined'])) {
            return;
        }
        $domainIds = array_map('intval', (array)($_POST['linked_domains_ids'] ?? []));
        MailServerDomain::syncForServer($serverId, $domainIds);
    }
}
