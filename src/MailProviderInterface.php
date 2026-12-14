<?php

namespace GlpiPlugin\Mailmanager;

/**
 * Hébergeur mail interrogeable par API (lecture seule).
 * Un hébergeur expose des « serveurs » (produits mail : MX Plan, Email Pro, Exchange…)
 * qui contiennent des boîtes.
 */
interface MailProviderInterface
{
    public function __construct(array $credentials, string $endpoint = '');

    /** Lève une exception si la connexion échoue. */
    public function testConnection(): bool;

    public static function getLabel(): string;

    /** @return array<string,string> code => libellé */
    public static function getEndpoints(): array;

    /** @return array<int,array{key:string,label:string,type:string,required:bool,help:string}> */
    public static function getCredentialFields(): array;

    /**
     * Serveurs (produits mail) de l'hébergeur.
     * @return array<int,array{ref:string,name:string,type:string,product:string}>
     *         type = standard|exchange|ms365 ; product = libellé du produit
     */
    public function listServers(): array;

    /**
     * Adresses des boîtes d'un serveur.
     * @return array<int,array{ref:string,email:string}>
     */
    public function listMailboxes(string $serverRef): array;

    /**
     * Détails d'un serveur (produit mail) chez l'hébergeur. Clés (toutes optionnelles sauf tech_name) :
     * tech_name, name, active(bool), state, domains(string[]), fqdn, weburl, offer, expiration(Y-m-d), spam[...], contacts[admin,tech,billing],
     * security[last_update,complexity,min_length,max_length,max_age,min_age,lockout_threshold,lockout_duration],
     * capacity[mailbox|redirect|mailinglist|responder => [max,used]], raw(array brut, pour diagnostic).
     */
    public function getServerDetails(string $serverRef): array;
}
