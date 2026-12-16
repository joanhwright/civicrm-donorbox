<?php
namespace Civi\Donorbox;

/**
 * Turns Donorbox data, from the API or from Donorbox's CSV exports, into one
 * plain shape the importer understands. Pure PHP: no CiviCRM calls, so it is
 * unit tested on its own (tests/unit).
 *
 * Donation:
 *   key          string  idempotency key, stored as the contribution's trxn_id:
 *                        the Stripe charge or PayPal transaction id, else
 *                        donorbox:<id> (API) or donorbox-receipt:<id> (CSV)
 *   donorbox_id  ?string Donorbox's donation id (API only; the CSV has none)
 *   status       string  paid, refunded, pending, ... (lower case)
 *   date         string  Y-m-d H:i:s in the site's timezone
 *   amount       float   gross amount, in currency
 *   currency     string  ISO code, upper case
 *   refunded     float   amount refunded so far
 *   fee          ?float  processing + platform fees, when known
 *   recurring    bool
 *   plan_id      ?string Donorbox plan id (CSV always; API when present)
 *   campaign     string  Donorbox campaign (form) name
 *   method       string  stripe, paypal, ach, us_bank_account, ... (lower case)
 *   comment      string
 *   utm          array   source, medium, campaign, term, content (non-empty only)
 *   donor        array   see donor()
 *
 * Plan:
 *   id, campaign, interval ('month'|'year'), amount, currency, status
 *   (active|paused|failed|cancelled|...), start_date, last_charge_date,
 *   next_charge_date, stopped_date (Y-m-d or Y-m-d H:i:s or NULL), method,
 *   donor
 */
class Normalize {

  /**
   * @param array $d One element of GET /api/v1/donations.
   * @param string $tz Timezone to express dates in (the site's).
   */
  public static function apiDonation(array $d, string $tz): array {
    $id = isset($d['id']) ? (string) $d['id'] : NULL;
    $method = strtolower((string) ($d['donation_type'] ?? ''));
    $processor = self::str($d['stripe_charge_id'] ?? '') ?: self::str($d['paypal_transaction_id'] ?? '');
    $planId = $d['plan_id'] ?? ($d['plan']['id'] ?? ($d['recurring_plan_id'] ?? NULL));
    return [
      'key' => $processor !== '' ? $processor : 'donorbox:' . $id,
      'donorbox_id' => $id,
      'status' => strtolower((string) ($d['status'] ?? '')),
      'date' => self::isoToLocal((string) ($d['donation_date'] ?? ''), $tz),
      'amount' => self::money($d['amount'] ?? 0),
      'currency' => strtoupper((string) ($d['currency'] ?? 'USD')),
      'refunded' => self::money($d['amount_refunded'] ?? 0),
      'fee' => isset($d['processing_fee']) ? self::money($d['processing_fee']) : NULL,
      'recurring' => (bool) ($d['recurring'] ?? FALSE),
      'plan_id' => $planId === NULL || $planId === '' ? NULL : (string) $planId,
      'campaign' => (string) ($d['campaign']['name'] ?? ''),
      'method' => $method,
      'comment' => self::str($d['comment'] ?? ''),
      'utm' => self::utm([
        'source' => $d['utm_source'] ?? '',
        'medium' => $d['utm_medium'] ?? '',
        'campaign' => $d['utm_campaign'] ?? '',
        'term' => $d['utm_term'] ?? '',
        'content' => $d['utm_content'] ?? '',
      ]),
      'donor' => self::donor($d['donor'] ?? []),
    ];
  }

  /**
   * @param array $p One element of GET /api/v1/plans.
   */
  public static function apiPlan(array $p, string $tz): array {
    return [
      'id' => (string) ($p['id'] ?? ''),
      'campaign' => (string) ($p['campaign']['name'] ?? ''),
      'interval' => self::interval((string) ($p['type'] ?? 'monthly')),
      'amount' => self::money($p['amount'] ?? 0),
      'currency' => strtoupper((string) ($p['currency'] ?? 'USD')),
      'status' => strtolower((string) ($p['status'] ?? '')),
      'start_date' => self::anyDate((string) ($p['started_at'] ?? ''), $tz),
      'last_charge_date' => self::anyDate((string) ($p['last_donation_date'] ?? ''), $tz),
      'next_charge_date' => self::anyDate((string) ($p['next_donation_date'] ?? ''), $tz),
      'stopped_date' => NULL,
      'method' => strtolower((string) ($p['payment_method'] ?? '')),
      'donor' => self::donor($p['donor'] ?? []),
    ];
  }

  /**
   * @param array $r One row of Donorbox's donations CSV export, keyed by header.
   * @param string $csvTz Timezone the export's times are in.
   * @param string $tz Timezone to express dates in (the site's).
   */
  public static function csvDonation(array $r, string $csvTz, string $tz): array {
    $processor = self::str($r['Stripe Charge Id'] ?? '') ?: self::str($r['Pay Pal Transaction Id'] ?? '');
    $receipt = self::str($r['Receipt Id'] ?? '');
    $fee = (isset($r['Total Fee']) && $r['Total Fee'] !== '') ? self::money($r['Total Fee']) : NULL;
    return [
      'key' => $processor !== '' ? $processor : 'donorbox-receipt:' . $receipt,
      'donorbox_id' => NULL,
      'status' => strtolower(self::str($r['Status'] ?? 'paid')) ?: 'paid',
      'date' => self::usDate(self::str($r['Donated At'] ?? ''), $csvTz, $tz),
      'amount' => self::money($r['Amount'] ?? 0),
      'currency' => strtoupper(self::str($r['Currency'] ?? 'USD')) ?: 'USD',
      'refunded' => 0.0,
      'fee' => $fee,
      'recurring' => strtolower(self::str($r['Recurring Donation'] ?? '')) === 'yes',
      'plan_id' => self::str($r['Recurring Plan Id'] ?? '') ?: NULL,
      'campaign' => self::str($r['Campaign'] ?? ''),
      'method' => strtolower(self::str($r['Payment Method'] ?? '')),
      'comment' => self::str($r['Donor Comment'] ?? ''),
      'utm' => self::utm([
        'source' => $r['UTM Source'] ?? '',
        'medium' => $r['UTM Medium'] ?? '',
        'campaign' => $r['UTM Campaign'] ?? '',
        'term' => $r['UTM Term'] ?? '',
        'content' => $r['UTM Content'] ?? '',
      ]),
      'donor' => self::donor([
        'id' => $r['Donor Id'] ?? '',
        'first_name' => $r["Donor's First Name"] ?? '',
        'last_name' => $r["Donor's Last Name"] ?? '',
        'email' => $r['Donor Email'] ?? '',
        'phone' => $r['Phone'] ?? '',
        'address' => $r['Address'] ?? '',
        'address_line_2' => $r['Address 2'] ?? '',
        'city' => $r['City'] ?? '',
        'state' => $r['State / Province'] ?? '',
        'zip_code' => $r['Postal Code'] ?? '',
        'country' => $r['Country'] ?? '',
        'employer' => $r['Employer'] ?? '',
        'occupation' => $r['Occupation'] ?? '',
      ]),
    ];
  }

  /**
   * @param array $r One row of Donorbox's recurring plans CSV export.
   */
  public static function csvPlan(array $r, string $csvTz, string $tz): array {
    return [
      'id' => self::str($r['Id'] ?? ''),
      'campaign' => self::str($r['Campaign'] ?? ''),
      'interval' => self::interval(self::str($r['Type'] ?? 'Monthly')),
      'amount' => self::money($r['Amount'] ?? 0),
      'currency' => strtoupper(self::str($r['Currency'] ?? 'USD')) ?: 'USD',
      'status' => strtolower(self::str($r['Status'] ?? '')),
      'start_date' => self::usDate(self::str($r['Started At'] ?? ''), $csvTz, $tz),
      'last_charge_date' => self::usDate(self::str($r['Last Donation Date'] ?? ''), $csvTz, $tz),
      'next_charge_date' => self::usDate(self::str($r['Next Chargeable Date'] ?? ''), $csvTz, $tz),
      'stopped_date' => self::usDate(self::str($r['Stopped Date'] ?? ''), $csvTz, $tz),
      'method' => strtolower(self::str($r['Payment Method'] ?? '')),
      'donor' => self::donor([
        'id' => '',
        'first_name' => $r['First Name'] ?? '',
        'last_name' => $r['Last Name'] ?? '',
        'email' => $r['Email'] ?? '',
        'phone' => $r['Phone'] ?? '',
        'address' => $r['Address'] ?? '',
        'address_line_2' => $r['Address 2'] ?? '',
        'city' => $r['City'] ?? '',
        'state' => $r['State / Province'] ?? '',
        'zip_code' => $r['Postal Code'] ?? '',
        'country' => $r['Country'] ?? '',
      ]),
    ];
  }

  /**
   * A donor, from the API's donor object or the same keys built from a CSV row.
   */
  public static function donor(array $d): array {
    $first = self::str($d['first_name'] ?? '');
    $last = self::str($d['last_name'] ?? '');
    if ($first === '' && $last === '' && self::str($d['name'] ?? '') !== '') {
      $parts = preg_split('/\s+/', self::str($d['name']), 2);
      $first = $parts[0];
      $last = $parts[1] ?? '';
    }
    return [
      'id' => self::str((string) ($d['id'] ?? '')),
      'first_name' => $first,
      'last_name' => $last,
      'email' => strtolower(self::str($d['email'] ?? '')),
      'phone' => self::str($d['phone'] ?? ''),
      'street' => self::str($d['address'] ?? ''),
      'street2' => self::str($d['address_line_2'] ?? ($d['address_2'] ?? '')),
      'city' => self::str($d['city'] ?? ''),
      'state' => self::str($d['state'] ?? ''),
      'postal' => self::str($d['zip_code'] ?? ''),
      'country' => self::str($d['country'] ?? ''),
      'employer' => self::str($d['employer'] ?? ''),
      'occupation' => self::str($d['occupation'] ?? ''),
    ];
  }

  /**
   * Donorbox plan type to a CiviCRM frequency unit.
   */
  public static function interval(string $type): string {
    $t = strtolower(trim($type));
    if (in_array($t, ['annual', 'annually', 'yearly', 'year'], TRUE)) {
      return 'year';
    }
    if (in_array($t, ['quarterly', 'quarter'], TRUE)) {
      return 'quarter';
    }
    if (in_array($t, ['weekly', 'week'], TRUE)) {
      return 'week';
    }
    return 'month';
  }

  /**
   * "1,234.50", "$12", 12.5 or NULL to a float.
   */
  public static function money($v): float {
    if (is_int($v) || is_float($v)) {
      return (float) $v;
    }
    $s = preg_replace('/[^0-9.\-]/', '', (string) $v);
    return $s === '' || $s === '-' ? 0.0 : (float) $s;
  }

  /**
   * ISO 8601 (the API, UTC) to Y-m-d H:i:s in $tz. '' if unreadable.
   */
  public static function isoToLocal(string $iso, string $tz): string {
    if (trim($iso) === '') {
      return '';
    }
    try {
      $dt = new \DateTimeImmutable($iso);
    }
    catch (\Exception $e) {
      return '';
    }
    return $dt->setTimezone(new \DateTimeZone($tz))->format('Y-m-d H:i:s');
  }

  /**
   * A plan date from the API: either a plain date (kept as is) or an ISO
   * timestamp (converted to $tz).
   */
  public static function anyDate(string $s, string $tz): ?string {
    $s = trim($s);
    if ($s === '') {
      return NULL;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
      return $s;
    }
    $local = self::isoToLocal($s, $tz);
    return $local === '' ? NULL : $local;
  }

  /**
   * The CSV exports' "MM/DD/YYYY HH:MM:SS" (in $csvTz) or "MM/DD/YYYY", or
   * ISO "YYYY-MM-DD", to Y-m-d H:i:s in $tz (date-only values stay dates).
   * NULL for empty or unreadable values (Donorbox writes "'-" for none).
   */
  public static function usDate(string $s, string $csvTz, string $tz): ?string {
    $s = trim($s, " \t'");
    if ($s === '' || $s === '-') {
      return NULL;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
      return $s;
    }
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $s, $m)) {
      return sprintf('%04d-%02d-%02d', $m[3], $m[1], $m[2]);
    }
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4}) (\d{1,2}):(\d{2})(?::(\d{2}))?$#', $s, $m)) {
      $dt = new \DateTimeImmutable(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[3], $m[1], $m[2], $m[4], $m[5], $m[6] ?? 0), new \DateTimeZone($csvTz));
      return $dt->setTimezone(new \DateTimeZone($tz))->format('Y-m-d H:i:s');
    }
    return NULL;
  }

  private static function utm(array $u): array {
    $out = [];
    foreach ($u as $k => $v) {
      $v = self::str((string) ($v ?? ''));
      if ($v !== '') {
        $out[$k] = $v;
      }
    }
    return $out;
  }

  private static function str($v): string {
    return $v === NULL ? '' : trim((string) $v);
  }

}
