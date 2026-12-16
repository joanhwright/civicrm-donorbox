<?php
/**
 * Settings for Donorbox Sync. They appear on the settings page at
 * Administer > Donorbox Sync Settings (civicrm/admin/setting/donorbox), built
 * by the setting-admin mixin from the 'settings_pages' entries below.
 *
 * Credentials can also be pinned in civicrm.settings.php instead of the
 * database, which keeps them out of backups and the admin screen:
 *
 *   global $civicrm_setting;
 *   $civicrm_setting['domain']['donorbox_email'] = 'login@example.org';
 *   $civicrm_setting['domain']['donorbox_api_key'] = '...';
 *
 * A key typed into the settings page is stored encrypted with CiviCRM's
 * credential key (see Civi\Donorbox\Credentials).
 */


$page = ['donorbox' => ['weight' => 10]];

return [
  'donorbox_email' => [
    'name' => 'donorbox_email',
    'type' => 'String',
    'html_type' => 'text',
    'default' => '',
    'title' => 'Donorbox login email',
    'description' => 'The email you sign in to Donorbox with. The API uses it with the API key.',
    'is_domain' => 1,
    'is_contact' => 0,
    'settings_pages' => $page,
  ],
  'donorbox_api_key' => [
    'name' => 'donorbox_api_key',
    'type' => 'String',
    'html_type' => 'password',
    'default' => '',
    'title' => 'Donorbox API key',
    'description' => 'From Donorbox: Account > API & Zapier. Stored encrypted.',
    'is_domain' => 1,
    'is_contact' => 0,
    'on_change' => [['Civi\\Donorbox\\Credentials', 'encryptOnSave']],
    'settings_pages' => $page,
  ],
  'donorbox_financial_type_onetime' => [
    'name' => 'donorbox_financial_type_onetime',
    'type' => 'Integer',
    'html_type' => 'select',
    'default' => 1,
    'title' => 'Financial type for one-time donations',
    'is_domain' => 1,
    'is_contact' => 0,
    'pseudoconstant' => ['table' => 'civicrm_financial_type', 'keyColumn' => 'id', 'labelColumn' => 'name'],
    'settings_pages' => $page,
  ],
  'donorbox_financial_type_recurring' => [
    'name' => 'donorbox_financial_type_recurring',
    'type' => 'Integer',
    'html_type' => 'select',
    'default' => 1,
    'title' => 'Financial type for recurring donations',
    'description' => 'Used for recurring plans and each of their charges.',
    'is_domain' => 1,
    'is_contact' => 0,
    'pseudoconstant' => ['table' => 'civicrm_financial_type', 'keyColumn' => 'id', 'labelColumn' => 'name'],
    'settings_pages' => $page,
  ],
  'donorbox_payment_instrument' => [
    'name' => 'donorbox_payment_instrument',
    'type' => 'Integer',
    'html_type' => 'select',
    'default' => NULL,
    'title' => 'Payment method',
    'description' => 'Recorded on every imported contribution. Leave empty to use Credit Card for card payments and EFT for bank payments.',
    'is_domain' => 1,
    'is_contact' => 0,
    'pseudoconstant' => ['optionGroupName' => 'payment_instrument'],
    'settings_pages' => $page,
  ],
  'donorbox_membership_map' => [
    'name' => 'donorbox_membership_map',
    'type' => 'String',
    'html_type' => 'textarea',
    'default' => '',
    'title' => 'Memberships from recurring plans',
    'description' => 'One line per Donorbox campaign whose recurring plans are memberships: <code>Campaign name = Membership type</code>. Use <code>* = Membership type</code> for every campaign. Each paid charge extends the membership by the plan\'s interval (a month or a year). Leave empty for no memberships.',
    'is_domain' => 1,
    'is_contact' => 0,
    'settings_pages' => $page,
  ],
  'donorbox_lookback_days' => [
    'name' => 'donorbox_lookback_days',
    'type' => 'Integer',
    'html_type' => 'number',
    'default' => 14,
    'title' => 'Look-back window (days)',
    'description' => 'Each sync re-reads donations this many days back, because bank (ACH) payments can take over a week to clear. Re-reading is harmless: already-imported donations are skipped.',
    'is_domain' => 1,
    'is_contact' => 0,
    'settings_pages' => $page,
  ],
  'donorbox_alert_email' => [
    'name' => 'donorbox_alert_email',
    'type' => 'String',
    'html_type' => 'text',
    'default' => '',
    'title' => 'Email for sync failures',
    'description' => 'Sent a message when a scheduled sync fails. Leave empty to rely on the scheduled job log only.',
    'is_domain' => 1,
    'is_contact' => 0,
    'settings_pages' => $page,
  ],
  // Internal: where the last successful sync got to. Not on the settings page.
  'donorbox_last_sync' => [
    'name' => 'donorbox_last_sync',
    'type' => 'String',
    'html_type' => 'text',
    'default' => '',
    'title' => 'Donorbox: last successful sync',
    'is_domain' => 1,
    'is_contact' => 0,
  ],
];
