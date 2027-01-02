<?php
// SPDX-License-Identifier: Apache-2.0
//
// account_level_once.php: send an account-level email template to a client only once
//
// WHY THIS EXISTS: a Product/Service email rule sends once per matching service, so a client
// with five services gets five copies of a message that is about the account.
//
// Deploy to <whmcs_root>/includes/hooks/account_level_once.php and put your own template names
// in $accountLevel. It reads three tables and can stop a mail; it writes nothing.
// Test: php whmcs/hooks/tests/accountLevelOnceTest.php
//
// The article that explains it:
// https://dev.to/vainamoinen/whmcs-email-marketer-sends-one-email-per-service-2ggl

// includes/hooks/account_level_once.php
// Stop an account-level template from reaching the same client twice within 30 days.
use WHMCS\Database\Capsule;

if (!function_exists('add_hook') || !defined('ROOTDIR')) { return; } // outside WHMCS: register nothing

add_hook('EmailPreSend', 1, function ($vars) {
    static $sentThisRun = [];

    // Product/Service-rule templates that should reach a client once, exactly as named in WHMCS.
    $accountLevel = ['Welcome Tips', 'Where To Find Help'];
    $template = (string) ($vars['messagename'] ?? '');
    if (!in_array($template, $accountLevel, true)) {
        return [];
    }

    try {
        $clientId = (int) Capsule::table('tblhosting')
            ->where('id', (int) ($vars['relid'] ?? 0))
            ->value('userid');
        if ($clientId <= 0) {
            return [];
        }
        $key = $clientId . '|' . $template;
        if (isset($sentThisRun[$key])) {
            return ['abortsend' => true];
        }

        $subject = (string) Capsule::table('tblemailtemplates')
            ->where('name', $template)
            ->where('language', '')
            ->value('subject');
        $alreadySent = $subject !== '' && Capsule::table('tblemails')
            ->where('userid', $clientId)
            ->where('subject', $subject)
            ->where('date', '>=', date('Y-m-d H:i:s', strtotime('-30 days')))
            ->exists();
        if ($alreadySent) {
            return ['abortsend' => true];
        }
        $sentThisRun[$key] = true;
    } catch (\Throwable $e) {
        logActivity('account_level_once: check skipped for "' . $template . '": ' . $e->getMessage());
    }
    return [];
});
