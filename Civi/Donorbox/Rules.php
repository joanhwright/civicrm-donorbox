<?php
namespace Civi\Donorbox;

/**
 * The decisions the importer makes, as small pure functions: statuses,
 * payment methods, membership dates, which campaigns are memberships.
 * No CiviCRM calls; unit tested in tests/unit.
 */
class Rules {

  /**
   * CiviCRM contribution status name for a normalized donation.
   */
  public static function contributionStatus(array $donation): string {
    $status = $donation['status'];
    if ($status === 'refunded' || ($donation['refunded'] > 0 && $donation['refunded'] + 0.005 >= $donation['amount'])) {
      return 'Refunded';
    }
    switch ($status) {
      case 'paid':
      case 'succeeded':
      case 'completed':
        return 'Completed';

      case 'pending':
      case 'processing':
        return 'Pending';

      case 'failed':
        return 'Failed';

      case 'cancelled':
      case 'canceled':
        return 'Cancelled';
    }
    return 'Pending';
  }

  /**
   * Is a partial refund recorded on this donation? (Completed, with a note.)
   */
  public static function isPartialRefund(array $donation): bool {
    return $donation['refunded'] > 0 && $donation['refunded'] + 0.005 < $donation['amount'];
  }

  /**
   * CiviCRM recurring contribution status name for a Donorbox plan status.
   * Donorbox: active, paused, failed, cancelled (and possibly others).
   */
  public static function recurStatus(string $planStatus): string {
    switch ($planStatus) {
      case 'active':
        return 'In Progress';

      case 'cancelled':
      case 'canceled':
      case 'stopped':
        return 'Cancelled';

      case 'failed':
        return 'Failed';

      case 'completed':
      case 'finished':
        return 'Completed';
    }
    // paused and anything unknown: not charging now, not ended.
    return 'Pending';
  }

  /**
   * Default CiviCRM payment instrument name for a Donorbox payment method,
   * used when no fixed payment method is configured. NULL: leave unset.
   */
  public static function paymentInstrument(string $method): ?string {
    switch ($method) {
      case 'stripe':
      case 'credit_card':
      case 'card':
      case 'apple_pay':
      case 'google_pay':
      case 'link':
      case 'paypal':
        return 'Credit Card';

      case 'ach':
      case 'us_bank_account':
      case 'sepa_debit':
      case 'bacs_debit':
      case 'becs_debit':
      case 'external_bank_transfer':
        return 'EFT';

      case 'check':
      case 'cheque':
        return 'Check';

      case 'cash':
        return 'Cash';
    }
    return NULL;
  }

  /**
   * End date of a membership paid by one charge: the charge date plus one
   * plan interval, less a day (CiviCRM's convention: a month from Jan 15 runs
   * to Feb 14). Month arithmetic clamps to the end of the month, so Jan 31
   * plus a month is Feb 28 (or 29), not Mar 3.
   *
   * @param string $chargeDate Y-m-d or Y-m-d H:i:s.
   * @param string $interval month, year, quarter or week.
   * @return string Y-m-d
   */
  public static function membershipEnd(string $chargeDate, string $interval): string {
    $d = new \DateTimeImmutable(substr($chargeDate, 0, 10));
    switch ($interval) {
      case 'year':
        $next = self::addMonths($d, 12);
        break;

      case 'quarter':
        $next = self::addMonths($d, 3);
        break;

      case 'week':
        $next = $d->modify('+7 days');
        break;

      default:
        $next = self::addMonths($d, 1);
    }
    return $next->modify('-1 day')->format('Y-m-d');
  }

  /**
   * Adds months without PHP's overflow (Jan 31 + 1 month = Feb 28/29).
   */
  public static function addMonths(\DateTimeImmutable $d, int $months): \DateTimeImmutable {
    $y = (int) $d->format('Y');
    $m = (int) $d->format('n') + $months;
    $y += intdiv($m - 1, 12);
    $m = (($m - 1) % 12) + 1;
    $day = min((int) $d->format('j'), (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t'));
    return $d->setDate($y, $m, $day);
  }

  /**
   * Parses the "Memberships from recurring plans" setting into
   * [campaign name (lower case) or '*' => membership type name].
   * Lines look like "Campaign name = Membership type"; blank lines and lines
   * starting with # are ignored. The last "=" splits, so campaign names may
   * contain "=".
   */
  public static function parseMembershipMap(string $setting): array {
    $map = [];
    foreach (preg_split('/\R/', $setting) as $line) {
      $line = trim($line);
      if ($line === '' || $line[0] === '#') {
        continue;
      }
      $pos = strrpos($line, '=');
      if ($pos === FALSE) {
        continue;
      }
      $campaign = trim(substr($line, 0, $pos));
      $type = trim(substr($line, $pos + 1));
      if ($campaign !== '' && $type !== '') {
        $map[$campaign === '*' ? '*' : mb_strtolower($campaign)] = $type;
      }
    }
    return $map;
  }

  /**
   * Membership type name for a campaign, or NULL if its plans aren't
   * memberships. An exact campaign line wins over "*".
   */
  public static function membershipTypeFor(array $map, string $campaign): ?string {
    $c = mb_strtolower(trim($campaign));
    return $map[$c] ?? ($map['*'] ?? NULL);
  }

}
