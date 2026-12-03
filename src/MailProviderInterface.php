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
}
