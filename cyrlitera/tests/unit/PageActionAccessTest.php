<?php
/**
 * Tests for the settings page action boundary.
 *
 * @package Cyrlitera
 */

namespace WBCR\Factory_Templates_134\Pages {
	/**
	 * Minimal page base used by the isolated access test.
	 */
	class PageBase {
	}
}

namespace {
	use PHPUnit\Framework\TestCase;

	require_once dirname( __DIR__, 2 ) . '/admin/pages/class-page-cyrlitera.php';

	/**
	 * Expose the inherited action hook as a public test seam.
	 */
	class WCTR_Test_Cyrlitera_Page extends WCTR_CyrliteraPage {

		/**
		 * Skip framework construction in the isolated test.
		 */
		public function __construct() {
		}

		/**
		 * Check whether a page action can run.
		 *
		 * @return bool
		 */
		public function can_execute_action(): bool {
			return (bool) $this->OnActionExecuting( 'index' );
		}
	}

	/**
	 * Test the product page action boundary.
	 */
	final class PageActionAccessTest extends TestCase {

		/**
		 * Reset the isolated capability state.
		 */
		protected function setUp(): void {
			$GLOBALS['wctr_test_can_manage']        = false;
			$GLOBALS['wctr_test_permission_checks'] = 0;
		}

		/**
		 * Users outside the plugin policy cannot dispatch page actions.
		 */
		public function test_page_action_is_rejected_without_plugin_access(): void {
			$page = new WCTR_Test_Cyrlitera_Page();

			$this->assertFalse( $page->can_execute_action() );
			$this->assertSame( 1, $GLOBALS['wctr_test_permission_checks'] );
		}

		/**
		 * Users inside the plugin policy retain page actions.
		 */
		public function test_page_action_is_allowed_with_plugin_access(): void {
			$GLOBALS['wctr_test_can_manage'] = true;
			$page                           = new WCTR_Test_Cyrlitera_Page();

			$this->assertTrue( $page->can_execute_action() );
			$this->assertSame( 1, $GLOBALS['wctr_test_permission_checks'] );
		}
	}
}
