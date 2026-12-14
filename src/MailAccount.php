<?php

namespace GlpiPlugin\Mailmanager;

use CommonDBTM;
use Plugin;
use Session;

/**
 * Hébergeur mail : compte chez un fournisseur (OVH, plus tard MS365, Gandi…) permettant de
 * récupérer, par API, les serveurs mail puis les boîtes. Modèle : compte « DNS Hébergeurs ».
 */
class MailAccount extends CommonDBTM
{
    public static $rightname = Right::RIGHT_MAILACCOUNT;
    public $dohistory        = true;

    public function maybeRecursive(): bool { return true; }
    public function isEntityAssign(): bool  { return true; }
    public function canRecurs(): bool       { return Session::haveRight(self::$rightname, CREATE); }

    public static function getTypeName($nb = 0): string
    {
        return _n('Hébergeur mail', 'Hébergeurs mail', $nb, 'mailmanager');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_mailmanager_mailaccounts';
    }

    public static function getIcon(): string
    {
        return 'ti ti-cloud';
    }

    public static function getFormURL($full = true): string
    {
        return Plugin::getWebDir('mailmanager', $full) . '/front/mailaccount.form.php';
    }

    public static function getFormURLWithID($id = 0, $full = true): string
    {
        return self::getFormURL($full) . '?id=' . (int) $id;
    }

    public static function getSearchURL($full = true): string
    {
        return Plugin::getWebDir('mailmanager', $full) . '/front/mailaccount.php';
    }

    // ------------------------------------------------------------------
    // Formulaire
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $ong[static::getType() . '$main'] = __('Hébergeur', 'mailmanager');
        $this->addStandardTab(MailAccountTabs::class, $ong, $options);
        $this->addStandardTab(\Log::class, $ong, $options);
        return $ong;
    }

    /** Variables communes à la fiche de base et aux onglets. */
    public function getTemplateVars(array $options = []): array
    {
        $providers = MailProviderFactory::getAvailableProviders();
        $data      = [];
        foreach ($providers as $type => $label) {
            $data[$type] = [
                'label'     => $label,
                'endpoints' => MailProviderFactory::getEndpoints($type),
                'fields'    => MailProviderFactory::getCredentialFields($type),
            ];
        }

        $id = (int) ($this->fields['id'] ?? 0);

        // Valeurs réaffichées : champs « texte » uniquement (jamais les secrets)
        $values = [];
        if ($id > 0) {
            $saved = MailCredential::getForAccount($id);
            foreach (MailProviderFactory::getCredentialFields((string) ($this->fields['provider_type'] ?? '')) as $f) {
                if (($f['type'] ?? 'text') !== 'password' && isset($saved[$f['key']])) {
                    $values[$f['key']] = $saved[$f['key']];
                }
            }
        }

        $typeId = Config::getSupplierAccountTypeId();

        return [
            'accounts_class' => class_exists('\\GlpiPlugin\\Accounts\\Account') ? '\\GlpiPlugin\\Accounts\\Account' : null,
            'hashes_class'   => class_exists('\\GlpiPlugin\\Accounts\\Hash') ? '\\GlpiPlugin\\Accounts\\Hash' : null,
            'accounts_type_condition' => $typeId > 0 ? ['plugin_accounts_accounttypes_id' => $typeId] : [],
            'item'      => $this,
            'params'    => $options,
            'providers' => $providers,
            'js_data'   => json_encode([
                'providers'       => $data,
                'currentProvider' => (string) ($this->fields['provider_type'] ?? ''),
                'currentEndpoint' => (string) ($this->fields['endpoint'] ?? ''),
                'values'          => (object) $values,
                'definedKeys'     => $id > 0 ? MailCredential::getDefinedKeys($id) : [],
                'accountId'       => $id,
                'ajaxUrl'         => Plugin::getWebDir('mailmanager') . '/ajax/mailmanager.php',
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
            'can_edit'  => $id > 0 ? $this->canUpdateItem() : true,
        ];
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);

        $vars = $this->getTemplateVars($options);
        // La fiche de base ne reprend du gabarit GLPI que le nom ; le reste est placé par le plugin.
        $vars['field_order'] = ['name'];

        \Glpi\Application\View\TemplateRenderer::getInstance()->display('@mailmanager/mailaccount.form.html.twig', $vars);

        return true;
    }

    // ------------------------------------------------------------------
    // Options de recherche
    // ------------------------------------------------------------------

    public function rawSearchOptions(): array
    {
        $t = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(2)]];

        $tab[] = ['id' => 1, 'table' => $t, 'field' => 'name', 'name' => __('Nom'), 'datatype' => 'itemlink', 'massiveaction' => false];
        $tab[] = ['id' => 2, 'table' => $t, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false];
        $tab[] = ['id' => 10, 'table' => $t, 'field' => 'provider_type', 'name' => __('Hébergeur', 'mailmanager'), 'datatype' => 'specific', 'massiveaction' => false];
        $tab[] = ['id' => 11, 'table' => $t, 'field' => 'endpoint', 'name' => __('Endpoint / Région', 'mailmanager'), 'datatype' => 'string', 'massiveaction' => false];
        $tab[] = ['id' => 14, 'table' => $t, 'field' => 'is_active', 'name' => __('Actif', 'mailmanager'), 'datatype' => 'bool'];
        $tab[] = ['id' => 15, 'table' => $t, 'field' => 'last_sync_at', 'name' => __('Dernière synchronisation', 'mailmanager'), 'datatype' => 'datetime', 'massiveaction' => false];
        $tab[] = ['id' => 16, 'table' => $t, 'field' => 'comment', 'name' => __('Commentaire'), 'datatype' => 'text', 'massiveaction' => false];
        $tab[] = [
            'id' => 17, 'table' => 'glpi_suppliers', 'field' => 'name', 'name' => __('Fournisseur'),
            'datatype' => 'dropdown', 'joinparams' => ['jointype' => 'field', 'linkfield' => 'suppliers_id'],
        ];
        $tab[] = ['id' => 18, 'table' => $t, 'field' => 'provider_key_name', 'name' => __('Nom de la clé chez l\'hébergeur', 'mailmanager'), 'datatype' => 'string', 'massiveaction' => false];
        $tab[] = [
            'id' => 19, 'table' => 'glpi_groups', 'field' => 'completename', 'name' => __('Groupe'),
            'datatype' => 'dropdown', 'joinparams' => ['jointype' => 'field', 'linkfield' => 'groups_id'],
        ];
        $tab[] = [
            'id' => 20, 'table' => 'glpi_groups', 'field' => 'completename', 'name' => __('Groupe responsable'),
            'datatype' => 'dropdown', 'joinparams' => ['jointype' => 'field', 'linkfield' => 'groups_id_tech'],
        ];
        $tab[] = ['id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => __('Entité'), 'datatype' => 'dropdown', 'massiveaction' => false];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        if ($field === 'provider_type') {
            return MailProviderFactory::getLabel((string) $values[$field]);
        }
        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    // ------------------------------------------------------------------
    // Données
    // ------------------------------------------------------------------

    public function prepareInputForAdd($input)
    {
        $input = parent::prepareInputForAdd($input);
        if ($input === false) {
            return false;
        }
        return $this->cleanInput($input);
    }

    public function prepareInputForUpdate($input)
    {
        $input = parent::prepareInputForUpdate($input);
        if ($input === false) {
            return false;
        }
        return $this->cleanInput($input);
    }

    /** Les identifiants (cred_*) ne vont jamais dans la table du compte. */
    private function cleanInput(array $input): array
    {
        // Changement d'hébergeur : l'endpoint de l'ancien n'a plus de sens
        if (isset($input['provider_type'], $this->fields['provider_type'])
            && $input['provider_type'] !== $this->fields['provider_type']
            && !isset($input['endpoint'])) {
            $input['endpoint'] = '';
        }
        foreach (array_keys($input) as $key) {
            if (str_starts_with((string) $key, 'cred_')) {
                unset($input[$key]);
            }
        }
        return $input;
    }

    public function cleanDBonPurge()
    {
        MailCredential::deleteForAccount((int) $this->fields['id']);
    }

    /** Fournisseur API prêt à l'emploi pour ce compte. */
    public static function getProvider(int $id): MailProviderInterface
    {
        $acc = new self();
        if (!$acc->getFromDB($id)) {
            throw new \RuntimeException("Hébergeur #$id introuvable.");
        }
        return MailProviderFactory::create(
            (string) $acc->fields['provider_type'],
            MailCredential::getForAccount($id),
            (string) $acc->fields['endpoint']
        );
    }

    // ------------------------------------------------------------------
    // Synchronisation des serveurs (l'import des boîtes est volontairement désactivé pour l'instant)
    // ------------------------------------------------------------------

    /** Liste blanche des serveurs à importer (techniques, séparés par virgule/retour ligne). Vide = tous. */
    private function isWhitelisted(array $srv): bool
    {
        $raw = trim((string) ($this->fields['server_whitelist'] ?? ''));
        if ($raw === '') {
            return true;
        }
        $tokens = array_filter(array_map('trim', preg_split('/[\s,;]+/', strtolower($raw))));
        [, $id] = array_pad(explode(':', $srv['ref'], 2), 2, '');
        $candidates = [strtolower($id), strtolower($srv['name'])];
        if (str_contains($id, '/')) {
            $candidates[] = strtolower(substr($id, strrpos($id, '/') + 1));
        }
        return (bool) array_intersect($tokens, $candidates);
    }

    /** Entité déterminée par les domaines du serveur (le premier domaine connu de GLPI l'emporte). */
    public static function matchEntity(array $domains): ?array
    {
        global $DB;
        foreach ($domains as $name) {
            $row = $DB->request([
                'FROM'  => 'glpi_domains',
                'WHERE' => ['name' => strtolower((string) $name), 'is_deleted' => 0],
                'LIMIT' => 1,
            ])->current();
            if ($row) {
                return ['entities_id' => (int) $row['entities_id'], 'domain' => (string) $name];
            }
        }
        return null;
    }

    /** Entités accessibles (pour le choix manuel). */
    public static function getEntityChoices(): array
    {
        global $DB;
        $out = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'completename'],
            'FROM'   => 'glpi_entities',
            'WHERE'  => getEntitiesRestrictCriteria('glpi_entities', 'id', '', true),
            'ORDER'  => 'completename',
        ]) as $e) {
            $out[] = ['id' => (int) $e['id'], 'name' => (string) $e['completename']];
        }
        return $out;
    }

    /**
     * Recherche les serveurs de l'hébergeur et indique ceux à importer.
     * @return array<int,array<string,mixed>> ref, name, product, type, status (linked|auto|manual), entities_id, domains, server_id
     */
    public static function scan(int $id): array
    {
        global $DB;
        $acc = new self();
        if (!$acc->getFromDB($id)) {
            throw new \RuntimeException("Hébergeur #$id introuvable.");
        }
        $provider = self::getProvider($id);
        $out = [];
        foreach ($provider->listServers() as $srv) {
            if (!$acc->isWhitelisted($srv)) {
                continue;
            }
            $row = $DB->request([
                'FROM'  => MailServer::getTable(),
                'WHERE' => ['mailaccounts_id' => $id, 'provider_ref' => $srv['ref']],
            ])->current();
            $item = $srv + ['status' => 'linked', 'entities_id' => 0, 'domains' => [], 'server_id' => 0];
            if ($row) {
                continue; // déjà importé : n'a rien à faire dans « serveurs à importer »
            }
            try {
                $d = $provider->getServerDetails($srv['ref']);
            } catch (\Throwable $e) {
                $d = ['domains' => []];
            }
            $item['domains'] = $d['domains'] ?? [];
            $m = self::matchEntity($item['domains']);
            $item['status']      = $m ? 'auto' : 'manual';
            $item['entities_id'] = $m ? $m['entities_id'] : 0;
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Importe les serveurs choisis. $selection : ref => entities_id (0 = automatique, sinon choisi par l'utilisateur).
     * @return array{created:int,skipped:int,errors:string[]}
     */
    public static function importServers(int $id, array $selection): array
    {
        $acc = new self();
        if (!$acc->getFromDB($id)) {
            throw new \RuntimeException("Hébergeur #$id introuvable.");
        }
        $provider = self::getProvider($id);
        $res = ['created' => 0, 'skipped' => 0, 'errors' => []];
        $known = [];
        foreach ($provider->listServers() as $srv) {
            $known[$srv['ref']] = $srv;
        }
        foreach ($selection as $ref => $entityId) {
            $ref = (string) $ref;
            if (!isset($known[$ref]) || !$acc->isWhitelisted($known[$ref])) {
                $res['skipped']++;
                continue;
            }
            $srv = $known[$ref];
            try {
                $d = $provider->getServerDetails($ref);
            } catch (\Throwable $e) {
                $res['errors'][] = $srv['name'] . ' : ' . $e->getMessage();
                continue;
            }
            $entityId = (int) $entityId; // choix explicite de l'utilisateur, sinon entité du domaine
            if ($entityId <= 0) {
                $m = self::matchEntity($d['domains'] ?? []);
                $entityId = $m ? $m['entities_id'] : 0;
            }
            if ($entityId <= 0) {
                $res['skipped']++;
                $res['errors'][] = $srv['name'] . ' : entité non déterminée (aucun domaine connu de GLPI) — choisissez une entité.';
                continue;
            }
            $server = new MailServer();
            $sid = (int) $server->add([
                'name'            => $d['name'] !== '' ? $d['name'] : $srv['name'],
                'server_type'     => $srv['type'],
                'mailaccounts_id' => $id,
                'provider_ref'    => $ref,
                'users_id_tech'   => (int) \Session::getLoginUserID(),
                'entities_id'     => $entityId,
                'is_recursive'    => (int) $acc->fields['is_recursive'],
                'bill_notice_months'  => (int) ($acc->fields['renewal_months'] ?? 1),
                'bill_renewal_months' => (int) ($acc->fields['renewal_duration_months'] ?? 12),
                'comment'         => sprintf('Importé depuis %s.', $acc->fields['name']),
            ]);
            if ($sid <= 0) {
                $res['errors'][] = 'Serveur non créé : ' . $srv['name'];
                continue;
            }
            $server->getFromDB($sid);
            $server->syncFromProvider($d);
            $res['created']++;
        }
        $acc->update(['id' => $id, 'last_sync_at' => date('Y-m-d H:i:s')]);
        return $res;
    }

    /**
     * Empreinte (clé de chiffrement du plugin Accounts) applicable à une entité.
     * On remonte la hiérarchie en partant de l'entité du serveur (la plus proche d'abord) : la première
     * empreinte applicable (de l'entité elle-même, ou récursive d'un ancêtre) est retenue ;
     * à défaut, l'empreinte par défaut de la fiche de l'hébergeur.
     */
    public function resolveHashId(int $entityId): int
    {
        global $DB;
        if ($DB->tableExists('glpi_plugin_accounts_hashes') && $entityId >= 0) {
            $ids = array_values(getAncestorsOf('glpi_entities', $entityId));
            $ids[] = $entityId;
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $levels = [];
            foreach ($DB->request(['SELECT' => ['id', 'level'], 'FROM' => 'glpi_entities', 'WHERE' => ['id' => $ids], 'ORDER' => 'level DESC']) as $e) {
                $levels[] = (int) $e['id'];
            }
            foreach ($levels as $eid) {
                $crit = ['entities_id' => $eid];
                if ($eid !== $entityId) {
                    $crit['is_recursive'] = 1;
                }
                $h = $DB->request(['FROM' => 'glpi_plugin_accounts_hashes', 'WHERE' => $crit, 'ORDER' => 'id ASC', 'LIMIT' => 1])->current();
                if ($h) {
                    return (int) $h['id'];
                }
            }
        }
        return (int) ($this->fields['contact_hashes_id'] ?? 0);
    }

    /** Compte (plugin Accounts) d'un contact de l'hébergeur ; créé s'il n'existe pas. */
    public function resolveContactAccount(string $identity, int $entityId): int
    {
        global $DB;
        $identity = trim($identity);
        if ($identity === '' || !$DB->tableExists('glpi_plugin_accounts_accounts')) {
            return 0;
        }
        $row = $DB->request(['FROM' => 'glpi_plugin_accounts_accounts', 'WHERE' => ['name' => $identity, 'is_deleted' => 0]])->current();
        if ($row) {
            return (int) $row['id'];
        }
        $class = '\\GlpiPlugin\\Accounts\\Account';
        if (!class_exists($class)) {
            return 0;
        }
        $state = $DB->request(['FROM' => 'glpi_plugin_accounts_accountstates', 'WHERE' => ['name' => 'Actif']])->current();
        $add = [
            'name'                             => $identity,
            'entities_id'                      => $entityId,
            'comment'                          => 'Créé automatiquement depuis les contacts de l\'hébergeur (Mail Manager)',
            'plugin_accounts_accountstates_id' => $state ? (int) $state['id'] : 0,
            'plugin_accounts_accounttypes_id'  => Config::getSupplierAccountTypeId(),
        ];
        $hash = $this->resolveHashId($entityId);
        if ($hash > 0 && $DB->fieldExists('glpi_plugin_accounts_accounts', 'plugin_accounts_hashes_id')) {
            $add['plugin_accounts_hashes_id'] = $hash;
        }
        try {
            $acc = new $class();
            return (int) $acc->add($add);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Synchronisation rapide : met à jour les serveurs déjà importés. */
    public static function refreshServers(int $id): array
    {
        global $DB;
        $provider = self::getProvider($id);
        $res = ['updated' => 0, 'errors' => []];
        foreach ($DB->request(['FROM' => MailServer::getTable(), 'WHERE' => ['mailaccounts_id' => $id]]) as $row) {
            $server = new MailServer();
            $server->getFromDB((int) $row['id']);
            try {
                $server->syncFromProvider($provider->getServerDetails((string) $row['provider_ref']));
                $res['updated']++;
            } catch (\Throwable $e) {
                $res['errors'][] = $row['name'] . ' : ' . $e->getMessage();
            }
        }
        $acc = new self();
        $acc->update(['id' => $id, 'last_sync_at' => date('Y-m-d H:i:s')]);
        return $res;
    }
}
