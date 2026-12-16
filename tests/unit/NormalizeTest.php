<?php
namespace Civi\Donorbox\Tests;

use Civi\Donorbox\Normalize;
use PHPUnit\Framework\TestCase;

/**
 * Sample data follows Donorbox's API docs and the column names of its CSV
 * exports. All people and ids are made up.
 */
class NormalizeTest extends TestCase {

  const TZ = 'America/Los_Angeles';

  public function testApiDonation(): void {
    $d = Normalize::apiDonation([
      'id' => 1,
      'campaign' => ['id' => 2, 'name' => 'Become a Member'],
      'donor' => ['id' => 59, 'name' => 'Ada Example', 'first_name' => 'Ada', 'last_name' => 'Example', 'email' => ' Ada@Example.org ', 'address' => '123 6th St.', 'city' => 'Melbourne', 'state' => 'FL', 'zip_code' => '32904', 'country' => 'USA', 'employer' => NULL, 'occupation' => NULL],
      'amount' => '100.0',
      'recurring' => TRUE,
      'first_recurring_donation' => FALSE,
      'amount_refunded' => '0.0',
      'stripe_charge_id' => 'ch_TEST123',
      'status' => 'paid',
      'donation_type' => 'stripe',
      'donation_date' => '2017-12-21T17:54:13.432Z',
      'currency' => 'usd',
      'utm_source' => 'email',
      'utm_medium' => '',
      'processing_fee' => 0.59,
    ], self::TZ);
    $this->assertSame('ch_TEST123', $d['key']);
    $this->assertSame('1', $d['donorbox_id']);
    $this->assertSame('2017-12-21 09:54:13', $d['date']);
    $this->assertSame(100.0, $d['amount']);
    $this->assertSame('USD', $d['currency']);
    $this->assertTrue($d['recurring']);
    $this->assertNull($d['plan_id']);
    $this->assertSame('Become a Member', $d['campaign']);
    $this->assertSame(['source' => 'email'], $d['utm']);
    $this->assertSame('ada@example.org', $d['donor']['email']);
    $this->assertSame('', $d['donor']['employer']);
  }

  public function testApiDonationWithoutProcessorIdUsesDonorboxId(): void {
    $d = Normalize::apiDonation(['id' => 77, 'donation_type' => 'check', 'donation_date' => '', 'plan_id' => 168], self::TZ);
    $this->assertSame('donorbox:77', $d['key']);
    $this->assertSame('168', $d['plan_id']);
    $this->assertSame('', $d['date']);
  }

  public function testApiPlan(): void {
    $p = Normalize::apiPlan([
      'id' => 168,
      'campaign' => ['id' => 61, 'name' => 'Save the jungle campaign'],
      'donor' => ['id' => 384, 'first_name' => 'Bea', 'last_name' => 'Sample', 'email' => 'bea@example.org'],
      'type' => 'monthly',
      'amount' => '10.0',
      'payment_method' => 'Stripe',
      'started_at' => '2018-07-25',
      'last_donation_date' => '2018-07-25T05:00:00.000Z',
      'next_donation_date' => '2018-08-25',
      'status' => 'active',
    ], self::TZ);
    $this->assertSame('168', $p['id']);
    $this->assertSame('month', $p['interval']);
    $this->assertSame('2018-07-25', $p['start_date']);
    $this->assertSame('2018-07-24 22:00:00', $p['last_charge_date']);
    $this->assertSame('stripe', $p['method']);
  }

  public function testCsvDonation(): void {
    $d = Normalize::csvDonation([
      "Donor's First Name" => 'Cal',
      "Donor's Last Name" => 'Placeholder',
      'Donor Email' => 'cal@example.org',
      'Campaign' => 'Support Us!',
      'Amount' => '1,250.00',
      'Currency' => 'USD',
      'Total Fee' => '37.80',
      'Donated At' => '11/21/2026 11:58:59',
      'Receipt Id' => 'R-1',
      'Payment Method' => 'stripe',
      'Stripe Charge Id' => 'ch_ABC',
      'Pay Pal Transaction Id' => '',
      'Recurring Donation' => 'no',
      'Recurring Plan Id' => '',
      'Donor Id' => '42',
      'Status' => 'paid',
      'State / Province' => 'WA',
      'UTM Source' => 'paper_form',
    ], 'America/New_York', self::TZ);
    $this->assertSame('ch_ABC', $d['key']);
    $this->assertSame('2026-11-21 08:58:59', $d['date']);
    $this->assertSame(1250.0, $d['amount']);
    $this->assertSame(37.8, $d['fee']);
    $this->assertFalse($d['recurring']);
    $this->assertNull($d['plan_id']);
    $this->assertSame('42', $d['donor']['id']);
    $this->assertSame('WA', $d['donor']['state']);
    $this->assertSame(['source' => 'paper_form'], $d['utm']);
  }

  public function testCsvDonationWithoutProcessorIdUsesReceipt(): void {
    $d = Normalize::csvDonation(['Receipt Id' => '9001', 'Donated At' => '03/04/2024', 'Recurring Donation' => 'yes', 'Recurring Plan Id' => '1234567'], self::TZ, self::TZ);
    $this->assertSame('donorbox-receipt:9001', $d['key']);
    $this->assertSame('2024-03-04', $d['date']);
    $this->assertTrue($d['recurring']);
    $this->assertSame('1234567', $d['plan_id']);
    $this->assertSame('paid', $d['status']);
  }

  public function testCsvPlan(): void {
    $p = Normalize::csvPlan([
      'Id' => '1234567',
      'First Name' => 'Dee',
      'Last Name' => 'Fictional',
      'Email' => 'dee@example.org',
      'Campaign' => 'Become a member (annual)',
      'Type' => 'Annual',
      'Amount' => '120.00',
      'Currency' => 'USD',
      'Started At' => '01/05/2025 10:00:00',
      'Last Donation Date' => "'-",
      'Next Chargeable Date' => '',
      'Stopped Date' => '06/01/2026 12:00:00',
      'Payment Method' => 'PayPal',
      'Status' => 'cancelled',
    ], self::TZ, self::TZ);
    $this->assertSame('year', $p['interval']);
    $this->assertSame('2025-01-05 10:00:00', $p['start_date']);
    $this->assertNull($p['last_charge_date']);
    $this->assertNull($p['next_charge_date']);
    $this->assertSame('2026-06-01 12:00:00', $p['stopped_date']);
    $this->assertSame('paypal', $p['method']);
    $this->assertSame('cancelled', $p['status']);
  }

  public function testMoney(): void {
    $this->assertSame(1234.5, Normalize::money('$1,234.50'));
    $this->assertSame(0.0, Normalize::money(NULL));
    $this->assertSame(12.0, Normalize::money(12));
  }

  public function testDonorNameFallback(): void {
    $d = Normalize::donor(['name' => 'Mary Ann Example']);
    $this->assertSame('Mary', $d['first_name']);
    $this->assertSame('Ann Example', $d['last_name']);
  }

}
