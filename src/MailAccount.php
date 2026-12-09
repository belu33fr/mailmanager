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

        return [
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
    // Synchronisation : serveurs mail puis boîtes (création uniquement, jamais de suppression)
    // ------------------------------------------------------------------

    /**
     * @return array{servers_created:int,servers_existing:int,mailboxes_created:int,mailboxes_existing:int,errors:string[]}
     */
    public static function sync(int $id): array
    {
        global $DB;

        $acc = new self();
        if (!$acc->getFromDB($id)) {
            throw new \RuntimeException("Hébergeur #$id introuvable.");
        }
        $provider = self::getProvider($id);

        $res = ['servers_created' => 0, 'servers_existing' => 0, 'mailboxes_created' => 0, 'mailboxes_existing' => 0, 'errors' => []];
        $entity    = (int) $acc->fields['entities_id'];
        $recursive = (int) $acc->fields['is_recursive'];
        $techUser  = (int) \Session::getLoginUserID();

        foreach ($provider->listServers() as $srv) {
            // 1. Serveur
            $row = $DB->request([
                'FROM'  => MailServer::getTable(),
                'WHERE' => ['mailaccounts_id' => $id, 'provider_ref' => $srv['ref']],
            ])->current();

            if ($row) {
                $serverId = (int) $row['id'];
                $res['servers_existing']++;
            } else {
                $server   = new MailServer();
                $serverId = (int) $server->add([
                    'name'            => $srv['name'] . ' (' . $srv['product'] . ')',
                    'server_type'     => $srv['type'],
                    'mailaccounts_id' => $id,
                    'provider_ref'    => $srv['ref'],
                    'users_id_tech'   => $techUser,
                    'entities_id'     => $entity,
                    'is_recursive'    => $recursive,
                    'is_active'       => 1,
                    'comment'         => sprintf('Créé par synchronisation depuis %s.', $acc->fields['name']),
                ]);
                if ($serverId <= 0) {
                    $res['errors'][] = 'Serveur non créé : ' . $srv['name'];
                    continue;
                }
                $res['servers_created']++;
            }

            // 2. Boîtes du serveur
            try {
                $boxes = $provider->listMailboxes($srv['ref']);
            } catch (\Throwable $e) {
                $res['errors'][] = $srv['name'] . ' : ' . $e->getMessage();
                continue;
            }
            foreach ($boxes as $box) {
                $email = strtolower(trim((string) $box['email']));
                if ($email === '') {
                    continue;
                }
                $exists = $DB->request([
                    'FROM'  => MailObject::getTable(),
                    'WHERE' => ['email' => $email, 'mail_type' => MailObject::TYPE_MAILBOX],
                ])->current();
                if ($exists) {
                    $res['mailboxes_existing']++;
                    continue;
                }
                $obj = new MailObject();
                $oid = (int) $obj->add([
                    'mail_type'          => MailObject::TYPE_MAILBOX,
                    'email'              => $email,
                    'mailservers_id_in'  => $serverId,
                    'mailservers_id_out' => $serverId,
                    'entities_id'        => $entity,
                    'is_recursive'       => $recursive,
                    'is_active'          => 1,
                ]);
                if ($oid > 0) {
                    $res['mailboxes_created']++;
                } else {
                    $res['errors'][] = 'Boîte non créée : ' . $email;
                }
            }
        }

        $acc->update(['id' => $id, 'last_sync_at' => date('Y-m-d H:i:s')]);
        return $res;
    }
}
