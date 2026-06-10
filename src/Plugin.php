<?php
declare( strict_types=1 );

namespace AvadaMcp;

use AvadaMcp\Avada\ElementCatalog;
use AvadaMcp\Avada\ShortcodeParser;
use AvadaMcp\Mcp\Server;
use AvadaMcp\Mcp\ToolRegistry;
use AvadaMcp\Rest\McpController;
use AvadaMcp\Tools\AddMediaTool;
use AvadaMcp\Tools\CreatePageTool;
use AvadaMcp\Tools\GetElementSchemaTool;
use AvadaMcp\Tools\GetPageTool;
use AvadaMcp\Tools\ListElementsTool;
use AvadaMcp\Tools\ListMediaTool;
use AvadaMcp\Tools\ListPagesTool;
use AvadaMcp\Tools\UpdatePageTool;

/**
 * Main plugin container. Wires the MCP server, tools and REST endpoint together.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	private ToolRegistry $tools;

	private ElementCatalog $catalog;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->catalog = new ElementCatalog();
		$this->tools   = new ToolRegistry();
	}

	/**
	 * Runs on activation: generate an auth token if one is not already configured.
	 */
	public static function activate(): void {
		if ( ! get_option( 'avada_mcp_token' ) ) {
			add_option( 'avada_mcp_token', wp_generate_password( 40, false, false ) );
		}
	}

	public function boot(): void {
		$this->register_tools();

		$server     = new Server( $this->tools );
		$controller = new McpController( $server );

		add_action( 'rest_api_init', [ $controller, 'register_routes' ] );
	}

	public function catalog(): ElementCatalog {
		return $this->catalog;
	}

	public function tools(): ToolRegistry {
		return $this->tools;
	}

	private function register_tools(): void {
		$this->tools->add( new ListElementsTool( $this->catalog ) );
		$this->tools->add( new GetElementSchemaTool( $this->catalog ) );
		$this->tools->add( new CreatePageTool( $this->catalog ) );
		$this->tools->add( new UpdatePageTool( $this->catalog ) );
		$this->tools->add( new ListPagesTool() );
		$this->tools->add( new GetPageTool( new ShortcodeParser( $this->catalog ) ) );
		$this->tools->add( new AddMediaTool() );
		$this->tools->add( new ListMediaTool() );

		/**
		 * Allow third parties to register additional MCP tools.
		 *
		 * @param ToolRegistry $tools   The tool registry.
		 * @param ElementCatalog $catalog The Avada element catalog.
		 */
		do_action( 'avada_mcp_register_tools', $this->tools, $this->catalog );
	}
}
