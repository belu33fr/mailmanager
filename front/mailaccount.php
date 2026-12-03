<?php

include('../../../inc/includes.php');

use GlpiPlugin\Mailmanager\MailAccount;
use GlpiPlugin\Mailmanager\Menu;

Session::checkLoginUser();
Session::checkRight(MailAccount::$rightname, READ);

Html::header(
    MailAccount::getTypeName(2),
    $_SERVER['PHP_SELF'],
    Menu::MENU_SECTOR,
    'mailaccount'
);

Search::show(MailAccount::class);

Html::footer();
