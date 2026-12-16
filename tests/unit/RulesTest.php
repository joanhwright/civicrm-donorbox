<?php
namespace Civi\Donorbox\Tests;

use Civi\Donorbox\Rules;
use PHPUnit\Framework\TestCase;

class RulesTest extends TestCase {

  private function donation(array $over = []): array {
    return $over + ['status' => 'paid', 'amount' => 10.0, 'refunded' => 0.0];
  }

  public function testContributionStatus(): void {
    $this->assertSame('Completed', Rules::contributionStatus($this->donation()));
    $this->assertSame('Refunded', Rules::contributionStatus($this->donation(['status' => 'refunded'])));
    $this->assertSame('Refunded', Rules::contributionStatus($this->donation(['refunded' => 10.0])));
    // Partial refund stays Completed, flagged separately.
    $this->assertSame('Completed', Rules::contributionStatus($this->donation(['refunded' => 4.0])));
    $this->assertTrue(Rules::isPartialRefund($this->donation(['refunded' => 4.0])));
    $this->assertFalse(Rules::isPartialRefund($this->donation(['refunded' => 10.0])));
    $this->assertSame('Pending', Rules::contributionStatus($this->donation(['status' => 'pending'])));
    $this->assertSame('Failed', Rules::contributionStatus($this->donation(['status' => 'failed'])));
  }

  public function testRecurStatus(): void {
    $this->assertSame('In Progress', Rules::recurStatus('active'));
    $this->assertSame('Cancelled', Rules::recurStatus('cancelled'));
    $this->assertSame('Failed', Rules::recurStatus('failed'));
    $this->assertSame('Pending', Rules::recurStatus('paused'));
    $this->assertSame('Pending', Rules::recurStatus('something-new'));
  }

  public function testPaymentInstrument(): void {
    $this->assertSame('Credit Card', Rules::paymentInstrument('stripe'));
    $this->assertSame('Credit Card', Rules::paymentInstrument('google_pay'));
    $this->assertSame('EFT', Rules::paymentInstrument('ach'));
    $this->assertSame('EFT', Rules::paymentInstrument('us_bank_account'));
    $this->assertSame('Check', Rules::paymentInstrument('check'));
    $this->assertNull(Rules::paymentInstrument('cryptocurrency'));
  }

  public function testMembershipEndMonthly(): void {
    $this->assertSame('2026-02-14', Rules::membershipEnd('2026-01-15 09:30:00', 'month'));
    // End of month clamps instead of spilling into March.
    $this->assertSame('2026-02-27', Rules::membershipEnd('2026-01-31', 'month'));
    $this->assertSame('2028-02-28', Rules::membershipEnd('2028-01-29', 'month'));
    $this->assertSame('2027-01-14', Rules::membershipEnd('2026-12-15', 'month'));
  }

  public function testMembershipEndYearlyAndLeapDay(): void {
    $this->assertSame('2027-11-20', Rules::membershipEnd('2026-11-21', 'year'));
    $this->assertSame('2029-02-27', Rules::membershipEnd('2028-02-29', 'year'));
  }

  public function testMembershipMap(): void {
    $map = Rules::parseMembershipMap("# comment\nBecome a Member = Member\n\nAnnual = Member = Annual\n* = Supporter\nnot a line");
    $this->assertSame('Member', Rules::membershipTypeFor($map, 'become a member'));
    $this->assertSame('Annual', Rules::membershipTypeFor($map, 'Annual = Member'));
    $this->assertSame('Supporter', Rules::membershipTypeFor($map, 'Something else'));
    $this->assertNull(Rules::membershipTypeFor(Rules::parseMembershipMap(''), 'Anything'));
  }

}
