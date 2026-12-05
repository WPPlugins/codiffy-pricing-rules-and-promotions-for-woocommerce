<?php
/**
 * Context for condition evaluation: lazily loaded facts about the shopper, cart and checkout.
 *
 * @package Codiffy_Dynamic_Pricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lazy bag of facts about the shopper, cart and checkout.
 */
class Codiffy_DPD_Context {

	/**
	 * Current time in the store timezone.
	 *
	 * @var DateTimeImmutable
	 */
	public $now;

	/**
	 * Known values.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Callables that load a value the first time it is needed.
	 *
	 * @var array
	 */
	private $loaders;

	/**
	 * Constructor.
	 *
	 * @param array                  $data    Values.
	 * @param array                  $loaders Lazy loaders.
	 * @param DateTimeImmutable|null $now     Current time.
	 */
	public function __construct( array $data = array(), array $loaders = array(), $now = null ) {
		$this->data    = $data;
		$this->loaders = $loaders;
		$this->now     = $now instanceof DateTimeImmutable ? $now : new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Read a value.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		if ( ! array_key_exists( $key, $this->data ) && isset( $this->loaders[ $key ] ) ) {
			$this->data[ $key ] = call_user_func( $this->loaders[ $key ] );
		}
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $fallback;
	}

	/**
	 * Set a value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public function set( $key, $value ) {
		$this->data[ $key ] = $value;
	}
}
