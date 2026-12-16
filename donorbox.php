<?php
/**
 * Donorbox Sync for CiviCRM.
 *
 * Most of the extension is loaded by convention: classes under Civi/ (PSR-4),
 * settings in settings/, managed records in managed/ (mixins in info.xml).
 * The one thing that needs a hook is the APIv3 scheduled-job action in
 * api/v3/, because CiviCRM still finds APIv3 files on the include path.
 */

/**
 * Implements hook_civicrm_config().
 */
function donorbox_civicrm_config(&$config): void {
  static $done = FALSE;
  if ($done) {
    return;
  }
  $done = TRUE;
  set_include_path(__DIR__ . PATH_SEPARATOR . get_include_path());
}
