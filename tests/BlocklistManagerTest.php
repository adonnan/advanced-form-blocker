<?php
/**
 * Unit tests for Blocklist_Manager and Migrator.
 *
 * @package AdvancedFormBlocker
 */

use AdvancedFormBlocker\Blocklist_Manager;
use AdvancedFormBlocker\Migrator;
use PHPUnit\Framework\TestCase;

class BlocklistManagerTest extends TestCase {

	protected function setUp(): void {
		Advfb_Test_WP_State::reset();
	}

	public function test_normalizes_domains_and_emails_safely(): void {
		$manager = new Blocklist_Manager();

		$saved = $manager->save_blocklist(
			array(
				'  HTTPS://SpamDomain.com/path  ',
				'@Another.ORG',
				'*.XYZ',
				'invalid_no_dot',
				'',
				12345,
				'spamdomain.com',
			),
			array(
				'  SPAMMER@Example.COM ',
				'not-an-email',
				'',
				'spammer@example.com',
			)
		);

		$this->assertSame( array( '*.xyz', 'another.org', 'spamdomain.com' ), $saved['domains'] );
		$this->assertSame( array( 'spammer@example.com' ), $saved['emails'] );
	}

	public function test_blocks_exact_email_domain_subdomain_and_wildcard(): void {
		$manager = new Blocklist_Manager();
		$manager->save_blocklist(
			array( 'spamdomain.com', '*.xyz' ),
			array( 'badguy@allowed.com' )
		);

		// Exact email match.
		$r1 = $manager->check_email( 'BADGUY@allowed.com' );
		$this->assertTrue( $r1['blocked'] );
		$this->assertSame( 'email', $r1['reason'] );

		// Exact domain match.
		$r2 = $manager->check_email( 'someone@spamdomain.com' );
		$this->assertTrue( $r2['blocked'] );
		$this->assertSame( 'domain', $r2['reason'] );
		$this->assertSame( 'spamdomain.com', $r2['matched_rule'] );

		// Subdomain match (enabled by default).
		$r3 = $manager->check_email( 'user@mail.spamdomain.com' );
		$this->assertTrue( $r3['blocked'] );
		$this->assertSame( 'domain', $r3['reason'] );

		// Should NOT false-positive on suffix-similar domain.
		$r4 = $manager->check_email( 'user@notspamdomain.com' );
		$this->assertFalse( $r4['blocked'] );

		// Wildcard TLD match.
		$r5 = $manager->check_email( 'bot@promo.xyz' );
		$this->assertTrue( $r5['blocked'] );
		$this->assertSame( '*.xyz', $r5['matched_rule'] );

		// Clean allowed email.
		$r6 = $manager->check_email( 'customer@allowed.com' );
		$this->assertFalse( $r6['blocked'] );
	}

	public function test_respects_subdomain_matching_toggle(): void {
		$manager  = new Blocklist_Manager();
		$settings = Blocklist_Manager::get_default_settings();
		$settings['match_subdomains'] = false;
		$manager->update_settings( $settings );

		$manager->save_blocklist( array( 'spamdomain.com' ), array() );

		$this->assertTrue( $manager->check_email( 'a@spamdomain.com' )['blocked'] );
		$this->assertFalse( $manager->check_email( 'a@sub.spamdomain.com' )['blocked'] );
	}

	public function test_json_import_replace_and_merge(): void {
		$manager = new Blocklist_Manager();
		$manager->save_blocklist( array( 'old.com' ), array( 'old@example.com' ) );

		$merge = $manager->import_json_string(
			'{"domains":["new.com"],"emails":["new@example.com"]}',
			'merge'
		);
		$this->assertIsArray( $merge );
		$this->assertSame( 2, $merge['domains_count'] );
		$this->assertSame( 2, $merge['emails_count'] );

		$replace = $manager->import_json_string(
			'{"domains":["only.com"],"emails":[]}',
			'replace'
		);
		$this->assertIsArray( $replace );
		$this->assertSame( 1, $replace['domains_count'] );
		$this->assertSame( 0, $replace['emails_count'] );

		$bad = $manager->import_json_string( '{invalid json', 'replace' );
		$this->assertInstanceOf( WP_Error::class, $bad );
	}

	public function test_privacy_safe_logging_masks_exact_emails(): void {
		$manager  = new Blocklist_Manager();
		$settings = Blocklist_Manager::get_default_settings();
		$settings['enable_logging'] = true;
		$manager->update_settings( $settings );

		$manager->record_blocked_event( 'gravity_forms', 'email', 'secret@example.com', 'secret@example.com' );
		$manager->record_blocked_event( 'contact_form_7', 'domain', 'spam.org', 'a@spam.org' );

		$stats = $manager->get_stats();
		$this->assertSame( 2, $stats['total_blocked'] );
		$this->assertSame( 1, $stats['by_integration']['gravity_forms'] );

		$log = $manager->get_log();
		$this->assertCount( 2, $log );
		$this->assertSame( 'spam.org', $log[0]['rule'] );
		$this->assertSame( 's***@example.com', $log[1]['rule'] );
	}

	public function test_migrator_preserves_v1_options_and_enables_legacy_query_auth(): void {
		update_option( 'afb_api_key', 'legacy-secret-key-123' );
		update_option( 'afb_enable_api', '1' );
		update_option( 'afb_blocked_email_message', 'Custom v1 email msg' );
		update_option( 'afb_blocked_domain_message', 'Custom v1 domain msg' );

		Migrator::maybe_migrate();

		$manager = new Blocklist_Manager();
		$this->assertSame( 'legacy-secret-key-123', $manager->get_api_key() );
		$this->assertTrue( (bool) $manager->get_setting( 'enable_api' ) );
		$this->assertTrue( (bool) $manager->get_setting( 'allow_query_key_auth' ) );
		$this->assertSame( 'Custom v1 email msg', $manager->get_setting( 'blocked_email_message' ) );
		$this->assertSame( 'Custom v1 domain msg', $manager->get_setting( 'blocked_domain_message' ) );
	}
}
