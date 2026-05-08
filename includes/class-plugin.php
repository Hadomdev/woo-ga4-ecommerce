<?php
namespace SDM\GA4;

defined( 'ABSPATH' ) || exit;

class Plugin {

	private static ?Plugin $instance = null;

	public ServerEvents $server;
	public ClientEvents $client;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->server = new ServerEvents();
		$this->client = new ClientEvents();
	}

	public function boot(): void {
		$this->server->register();
		$this->client->register();
	}
}
