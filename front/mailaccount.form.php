<?php

include('../../../inc/includes.php');

use GlpiPlugin\Mailmanager\MailAccount;
use GlpiPlugin\Mailmanager\MailCredential;
use GlpiPlugin\Mailmanager\Menu;

Session::checkLoginUser();

/** Extrait les identifiants (champs cred_*) de la saisie. */
function mm_extract_credentials(array &$input): array
{
    $cred = [];
    foreach (array_keys($input) as $key) {
        if (str_starts_with((string) $key, 'cred_')) {
            $val = trim((string) $input[$key]);
            if ($val !== '') {
                $cred[substr((string) $key, 5)] = $val;
            }
            unset($input[$key]);
        }
    }
    return $cred;
}

$account = new MailAccount();

if (isset($_POST['add'])) {
    Session::checkRight(MailAccount::$rightname, CREATE);
    $input = $_POST;
    unset($input['add']);
    $cred  = mm_extract_credentials($input);
    $newId = $account->add($input);
    if ($newId && $cred) {
        MailCredential::saveForAccount((int) $newId, $cred);
    }
    if ($newId) {
        Html::redirect(MailAccount::getFormURLWithID((int) $newId));
    }
    Html::back();

} elseif (isset($_POST['update'])) {
    Session::checkRight(MailAccount::$rightname, UPDATE);
    $input = $_POST;
    $cred  = mm_extract_credentials($input);
    $account->update($input);
    if ($cred) {
        MailCredential::saveForAccount((int) $_POST['id'], $cred);
    }
    Html::back();

} elseif (isset($_POST['delete'])) {
    Session::checkRight(MailAccount::$rightname, DELETE);
    $account->delete($_POST);
    $account->redirectToList();

} elseif (isset($_POST['restore'])) {
    Session::checkRight(MailAccount::$rightname, DELETE);
    $account->restore($_POST);
    $account->redirectToList();

} elseif (isset($_POST['purge'])) {
    Session::checkRight(MailAccount::$rightname, PURGE);
    $account->delete($_POST, true);
    $account->redirectToList();

} else {
    Session::checkRight(MailAccount::$rightname, READ);
    $ID = (int) ($_GET['id'] ?? 0);
    if ($ID > 0) {
        $account->check($ID, READ);
    } else {
        $account->check(-1, CREATE);
    }

    Html::header(MailAccount::getTypeName(1), $_SERVER['PHP_SELF'], Menu::MENU_SECTOR, 'mailaccount');
    $account->display(['id' => $ID]);
    Html::footer();
}
