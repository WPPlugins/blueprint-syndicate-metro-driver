<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Data access for the migrator. Abstract so tests can run it in memory; the wpdb implementation follows.
 * Logical table names have no prefix (e.g. 'lddfw_tracking', 'mdrv_tracking').
 */

defined( 'ABSPATH' ) || exit;

abstract class Mdrv_Mig_Data {
	abstract public function state_get( $step, $mode );
	abstract public function state_put( $step, $mode, array $st );
	abstract public function state_clear( $mode );
	abstract public function lock_acquire();
	abstract public function lock_release();
	abstract public function table_exists( $name );
	abstract public function tables_like( $prefix );
	abstract public function order_ids_after( $after, $limit, array $keys );
	abstract public function order_ids_marked( $after, $limit );
	abstract public function order_meta_all( $id );
	abstract public function order_update_meta( $id, array $set );
	abstract public function order_delete_meta( $id, array $keys );
	abstract public function order_row( $id );
	/** Ids of orders not finished yet with this driver on them. */
	abstract public function open_orders_of_driver( $uid );
	abstract public function index_insert_ignore( array $row );
	abstract public function index_upsert( array $row );
	abstract public function index_delete( $id );
	abstract public function count_rows( $name );
	abstract public function tracking_batch( $after, $limit, $since_local );
	abstract public function tracking_existing( array $legacy_ids );
	abstract public function tracking_insert( array $row );
	abstract public function tracking_delete_migrated();
	abstract public function flagged_batch( $after, $limit, $since_local );
	abstract public function flagged_existing( array $legacy_ids );
	abstract public function flagged_insert( array $row );
	abstract public function flagged_delete_migrated();
	abstract public function table_pk( $name );
	abstract public function table_columns( $name );
	/** Copy rows src to dst (INSERT IGNORE). Returns array(last_pk, found, copied). With $after === null copies all. */
	abstract public function copy_batch( $src, $dst, $after, $limit, $commit, $upsert = false );
	abstract public function delete_copied( $src, $dst );
	abstract public function null_columns( $name, array $cols );
	abstract public function users_by_role( $role, $after, $limit );
	abstract public function user_ids_with_meta( array $keys, $after, $limit );
	abstract public function user_ids_meta_like( $prefix, $after, $limit );
	abstract public function option_names_like( array $prefixes );
	abstract public function cron_hooks();
	abstract public function unschedule_hook( $hook );
}

class Mdrv_Mig_Wpdb extends Mdrv_Mig_Data {

	private function p( $name ) {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	private function db() {
		global $wpdb;
		return $wpdb;
	}

	public function state_get( $step, $mode ) {
		$db  = $this->db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM ' . $this->p( 'mdrv_migration' ) . ' WHERE step = %s AND mode = %s', $step, $mode ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		return array(
			'cursor'   => (string) $row['cursor_pos'],
			'done'     => (int) $row['done'],
			'found'    => (int) $row['found'],
			'copied'   => (int) $row['copied'],
			'skipped'  => (int) $row['skipped'],
			'errors'   => (int) $row['errors'],
			'error_ids' => $row['error_ids'] ? (array) json_decode( $row['error_ids'], true ) : array(),
			'notes'    => $row['notes'] ? (array) json_decode( $row['notes'], true ) : array(),
			'started'  => $row['started_at'],
			'finished' => $row['finished_at'],
		);
	}

	public function state_put( $step, $mode, array $st ) {
		$db = $this->db();
		$db->replace( $this->p( 'mdrv_migration' ), array(
			'step'        => $step,
			'mode'        => $mode,
			'cursor_pos'  => (string) $st['cursor'],
			'done'        => (int) $st['done'],
			'found'       => (int) $st['found'],
			'copied'      => (int) $st['copied'],
			'skipped'     => (int) $st['skipped'],
			'errors'      => (int) $st['errors'],
			'error_ids'   => wp_json_encode( array_slice( $st['error_ids'], 0, 50 ) ),
			'notes'       => wp_json_encode( $st['notes'] ),
			'started_at'  => $st['started'],
			'finished_at' => $st['finished'],
		) );
	}

	public function state_clear( $mode ) {
		$db = $this->db();
		$db->delete( $this->p( 'mdrv_migration' ), array( 'mode' => $mode ) );
	}

	public function lock_acquire() {
		$name = 'mdrv_migrate_lock';
		if ( add_option( $name, time(), '', 'no' ) ) {
			return true;
		}
		if ( time() - (int) get_option( $name, 0 ) > 120 ) {
			update_option( $name, time(), false );
			return true;
		}
		return false;
	}

	public function lock_release() {
		delete_option( 'mdrv_migrate_lock' );
	}

	public function table_exists( $name ) {
		$db = $this->db();
		return $this->p( $name ) === $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $this->p( $name ) ) );
	}

	public function tables_like( $prefix ) {
		$db  = $this->db();
		$all = $db->get_col( $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $this->p( $prefix ) ) . '%' ) );
		$len = strlen( $db->prefix );
		return array_map( function ( $t ) use ( $len ) {
			return substr( $t, $len );
		}, (array) $all );
	}

	private function hpos() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	private function meta_tables() {
		$db = $this->db();
		$t  = array( array( $db->postmeta, 'post_id' ) );
		if ( $this->table_exists( 'wc_orders_meta' ) ) {
			$t[] = array( $db->prefix . 'wc_orders_meta', 'order_id' );
		}
		return $t;
	}

	public function order_ids_after( $after, $limit, array $keys ) {
		$db  = $this->db();
		$in  = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$ids = array();
		foreach ( $this->meta_tables() as $t ) {
			$sql   = "SELECT DISTINCT {$t[1]} FROM {$t[0]} WHERE {$t[1]} > %d AND meta_key IN ($in) ORDER BY {$t[1]} ASC LIMIT %d";
			$found = $db->get_col( $db->prepare( $sql, array_merge( array( (int) $after ), $keys, array( (int) $limit ) ) ) );
			$ids   = array_merge( $ids, array_map( 'intval', (array) $found ) );
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		return array_slice( $ids, 0, $limit );
	}

	public function order_ids_marked( $after, $limit ) {
		return $this->order_ids_after( $after, $limit, array( Mdrv_Keys::O_MIGRATED ) );
	}

	public function order_meta_all( $id ) {
		$o = wc_get_order( $id );
		if ( ! $o ) {
			return array();
		}
		$out = array();
		foreach ( $o->get_meta_data() as $m ) {
			$d = $m->get_data();
			$out[ $d['key'] ] = $d['value'];
		}
		return $out;
	}

	/**
	 * Order meta tables to write: the one WooCommerce reads (HPOS table or postmeta) and, when WooCommerce's compatibility
	 * sync is on, the other one too, so a switch of storage never loses what the migrator wrote.
	 *
	 * @return array list of array( table, id column )
	 */
	public static function plan_meta_targets( $hpos_on, $sync_on, $has_hpos_table, $prefix ) {
		$hpos = array( $prefix . 'wc_orders_meta', 'order_id' );
		$post = array( $prefix . 'postmeta', 'post_id' );
		if ( ! $has_hpos_table ) {
			return array( $post );
		}
		$first = $hpos_on ? $hpos : $post;
		$other = $hpos_on ? $post : $hpos;
		return $sync_on ? array( $first, $other ) : array( $first );
	}

	private function order_meta_targets() {
		$db   = $this->db();
		$list = self::plan_meta_targets( $this->hpos(), 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' ), $this->table_exists( 'wc_orders_meta' ), $db->prefix );
		foreach ( $list as $i => $t ) {
			if ( $t[0] === $db->prefix . 'postmeta' ) {
				$list[ $i ][0] = $db->postmeta;
			}
		}
		return $list;
	}

	private function order_cache_clear( $id ) {
		wp_cache_delete( (int) $id, 'orders' );
		wp_cache_delete( (int) $id, 'post_meta' );
		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( (int) $id );
		}
	}

	/*
	 * Direct SQL on purpose: saving the order object fires every plugin hook on the store (the old delivery plugin's order sync,
	 * webhooks) which is slow (about 100 ms an order) and would change legacy data. The caches of the order are cleared instead.
	 */
	public function order_update_meta( $id, array $set ) {
		$db = $this->db();
		foreach ( $this->order_meta_targets() as $t ) {
			list( $tbl, $col ) = $t;
			foreach ( $set as $k => $v ) {
				$db->delete( $tbl, array( $col => (int) $id, 'meta_key' => $k ) );
				$db->insert( $tbl, array( $col => (int) $id, 'meta_key' => $k, 'meta_value' => maybe_serialize( $v ) ) );
			}
		}
		$this->order_cache_clear( $id );
	}

	public function order_delete_meta( $id, array $keys ) {
		$db = $this->db();
		foreach ( $this->order_meta_targets() as $t ) {
			list( $tbl, $col ) = $t;
			foreach ( $keys as $k ) {
				$db->delete( $tbl, array( $col => (int) $id, 'meta_key' => $k ) );
			}
		}
		$this->order_cache_clear( $id );
	}

	public function open_orders_of_driver( $uid ) {
		$db   = $this->db();
		$fin  = array_merge( Mdrv_Keys::FINAL_STATUSES, Mdrv_Keys::EXTRA_FINAL_STATUSES ); // A legacy store's own statuses count too.
		$done = "'" . implode( "','", array_merge( $fin, array_map( function ( $s ) { return 'wc-' . $s; }, $fin ) ) ) . "'";
		$sql  = $this->hpos()
			? "SELECT DISTINCT o.id FROM {$db->prefix}wc_orders o JOIN {$db->prefix}wc_orders_meta m ON m.order_id = o.id WHERE m.meta_key IN ('lddfw_driverid', %s) AND m.meta_value = %s AND o.status NOT IN ($done)"
			: "SELECT DISTINCT p.ID FROM {$db->posts} p JOIN {$db->postmeta} m ON m.post_id = p.ID WHERE m.meta_key IN ('lddfw_driverid', %s) AND m.meta_value = %s AND p.post_type = 'shop_order' AND p.post_status NOT IN ($done)";
		return array_map( 'intval', (array) $db->get_col( $db->prepare( $sql, Mdrv_Keys::O_DRIVER, (string) (int) $uid ) ) );
	}

	public function order_row( $id ) {
		$o = wc_get_order( $id );
		if ( ! $o ) {
			return null;
		}
		return array(
			'status'         => $o->get_status(),
			'total'          => (float) $o->get_total(),
			'refund'         => (float) $o->get_total_refunded(),
			'payment_method' => (string) $o->get_payment_method(),
			'city'           => (string) ( $o->get_shipping_city() ? $o->get_shipping_city() : $o->get_billing_city() ),
		);
	}

	public function index_insert_ignore( array $row ) {
		$db = $this->db();
		$cols = array_keys( $row );
		$sql  = 'INSERT IGNORE INTO ' . $this->p( 'mdrv_order_index' ) . ' (' . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_map( function ( $v ) {
			return null === $v ? 'NULL' : '%s';
		}, $row ) ) . ')';
		$vals = array_values( array_filter( $row, function ( $v ) {
			return null !== $v;
		} ) );
		return 1 === (int) $db->query( $db->prepare( $sql, $vals ) );
	}

	public function index_upsert( array $row ) {
		$this->db()->replace( $this->p( 'mdrv_order_index' ), $row );
		return true;
	}

	public function index_delete( $id ) {
		$this->db()->delete( $this->p( 'mdrv_order_index' ), array( 'order_id' => (int) $id ) );
	}

	public function count_rows( $name ) {
		return $this->table_exists( $name ) ? (int) $this->db()->get_var( 'SELECT COUNT(*) FROM ' . $this->p( $name ) ) : 0;
	}

	public function tracking_batch( $after, $limit, $since_local ) {
		$db  = $this->db();
		$src = $this->p( 'lddfw_tracking' );
		$meta = $this->table_exists( 'mbd_tracking_meta' ) ? $this->p( 'mbd_tracking_meta' ) : '';
		$sel = "t.id, t.driver_id, t.latitude, t.longitude, t.speed, t.date";
		$join = '';
		if ( $meta ) {
			$sel .= ', m.device_time, m.received_at, m.accuracy, m.heading, m.speed AS m_speed, m.battery, m.charging, m.source, m.flag';
			$join = " LEFT JOIN $meta m ON m.tracking_id = t.id";
		}
		return (array) $db->get_results( $db->prepare( "SELECT $sel FROM $src t$join WHERE t.id > %d AND t.date >= %s ORDER BY t.id ASC LIMIT %d", (int) $after, $since_local, (int) $limit ), ARRAY_A );
	}

	public function tracking_existing( array $ids ) {
		return $this->existing( 'mdrv_tracking', $ids );
	}

	private function existing( $table, array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		$db = $this->db();
		$in = implode( ',', array_map( 'intval', $ids ) );
		return array_map( 'intval', (array) $db->get_col( 'SELECT legacy_id FROM ' . $this->p( $table ) . " WHERE legacy_id IN ($in)" ) );
	}

	public function tracking_insert( array $row ) {
		$db = $this->db();
		$db->suppress_errors( true );
		$r = $db->insert( $this->p( 'mdrv_tracking' ), $row );
		$db->suppress_errors( false );
		return 1 === (int) $r;
	}

	public function tracking_delete_migrated() {
		return (int) $this->db()->query( 'DELETE FROM ' . $this->p( 'mdrv_tracking' ) . ' WHERE legacy_id IS NOT NULL' );
	}

	public function flagged_batch( $after, $limit, $since_local ) {
		if ( ! $this->table_exists( 'mbd_tracking_flagged' ) ) {
			return array();
		}
		$db = $this->db();
		return (array) $db->get_results( $db->prepare( 'SELECT * FROM ' . $this->p( 'mbd_tracking_flagged' ) . ' WHERE id > %d ORDER BY id ASC LIMIT %d', (int) $after, (int) $limit ), ARRAY_A );
	}

	public function flagged_existing( array $ids ) {
		return $this->existing( 'mdrv_tracking_flagged', $ids );
	}

	public function flagged_insert( array $row ) {
		$db = $this->db();
		$db->suppress_errors( true );
		$r = $db->insert( $this->p( 'mdrv_tracking_flagged' ), $row );
		$db->suppress_errors( false );
		return 1 === (int) $r;
	}

	public function flagged_delete_migrated() {
		return (int) $this->db()->query( 'DELETE FROM ' . $this->p( 'mdrv_tracking_flagged' ) . ' WHERE legacy_id IS NOT NULL' );
	}

	public function table_columns( $name ) {
		return array_map( function ( $r ) {
			return $r['Field'];
		}, (array) $this->db()->get_results( 'SHOW COLUMNS FROM ' . $this->p( $name ), ARRAY_A ) );
	}

	public function table_pk( $name ) {
		$rows = (array) $this->db()->get_results( 'SHOW KEYS FROM ' . $this->p( $name ) . " WHERE Key_name = 'PRIMARY'", ARRAY_A );
		return array_map( function ( $r ) {
			return $r['Column_name'];
		}, $rows );
	}

	/** $upsert: REPLACE rows that already exist (cutover catch-up of staff tables); default is INSERT IGNORE. */
	public function copy_batch( $src, $dst, $after, $limit, $commit, $upsert = false ) {
		$db   = $this->db();
		$cols = array_values( array_intersect( $this->table_columns( $src ), $this->table_columns( $dst ) ) );
		$pk   = $this->table_pk( $src );
		if ( ! $cols ) {
			return array( null, 0, 0 );
		}
		$list  = '`' . implode( '`,`', $cols ) . '`';
		$s     = $this->p( $src );
		$d     = $this->p( $dst );
		$single = ( 1 === count( $pk ) && in_array( $pk[0], $cols, true ) );
		$where = '';
		$tail  = '';
		if ( $single && null !== $after ) {
			$col   = $pk[0];
			$where = $db->prepare( " WHERE `$col` > %d", (int) $after );
			$tail  = " ORDER BY `$col` ASC LIMIT " . (int) $limit;
		}
		$found = (int) $db->get_var( "SELECT COUNT(*) FROM (SELECT 1 FROM $s$where$tail) x" );
		if ( 0 === $found ) {
			return array( null, 0, 0 );
		}
		$last = null;
		if ( $single && null !== $after ) {
			$last = $db->get_var( "SELECT MAX(`{$pk[0]}`) FROM (SELECT `{$pk[0]}` FROM $s$where$tail) x" );
		}
		$copied = 0;
		if ( $commit ) {
			$copied = min( $found, (int) $db->query( ( $upsert ? "REPLACE INTO $d ($list) SELECT $list FROM $s$where$tail" : "INSERT IGNORE INTO $d ($list) SELECT $list FROM $s$where$tail" ) ) ); // REPLACE counts a replaced row twice
		} else {
			$copied = $found; // Dry run: upper bound; exact skipped count needs the target.
			if ( $single ) {
				$col    = $pk[0];
				$exists = (int) $db->get_var( "SELECT COUNT(*) FROM (SELECT `$col` FROM $s$where$tail) y WHERE `$col` IN (SELECT `$col` FROM $d)" );
				$copied = $found - $exists;
			}
		}
		return array( $last, $found, $copied );
	}

	public function delete_copied( $src, $dst ) {
		$pk = $this->table_pk( $src );
		if ( 1 !== count( $pk ) ) {
			return 0;
		}
		$c = $pk[0];
		return (int) $this->db()->query( 'DELETE FROM ' . $this->p( $dst ) . " WHERE `$c` IN (SELECT `$c` FROM " . $this->p( $src ) . ')' );
	}

	public function null_columns( $name, array $cols ) {
		$have = array_intersect( $cols, $this->table_columns( $name ) );
		if ( ! $have ) {
			return 0;
		}
		return (int) $this->db()->query( 'UPDATE ' . $this->p( $name ) . ' SET `' . implode( '` = NULL, `', $have ) . '` = NULL' );
	}

	public function users_by_role( $role, $after, $limit ) {
		$ids = get_users( array( 'role' => $role, 'fields' => 'ID', 'orderby' => 'ID', 'order' => 'ASC', 'number' => 1000000 ) );
		$ids = array_values( array_filter( array_map( 'intval', $ids ), function ( $i ) use ( $after ) {
			return $i > $after;
		} ) );
		return array_slice( $ids, 0, $limit );
	}

	public function user_ids_with_meta( array $keys, $after, $limit ) {
		$db = $this->db();
		$in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		return array_map( 'intval', (array) $db->get_col( $db->prepare( "SELECT DISTINCT user_id FROM {$db->usermeta} WHERE user_id > %d AND meta_key IN ($in) ORDER BY user_id ASC LIMIT %d", array_merge( array( (int) $after ), $keys, array( (int) $limit ) ) ) ) );
	}

	public function user_ids_meta_like( $prefix, $after, $limit ) {
		$db = $this->db();
		return array_map( 'intval', (array) $db->get_col( $db->prepare( "SELECT DISTINCT user_id FROM {$db->usermeta} WHERE user_id > %d AND meta_key LIKE %s ORDER BY user_id ASC LIMIT %d", (int) $after, $db->esc_like( $prefix ) . '%', (int) $limit ) ) );
	}

	public function option_names_like( array $prefixes ) {
		$db  = $this->db();
		$out = array();
		foreach ( $prefixes as $p ) {
			$out = array_merge( $out, (array) $db->get_col( $db->prepare( "SELECT option_name FROM {$db->options} WHERE option_name LIKE %s", $db->esc_like( $p ) . '%' ) ) );
		}
		sort( $out );
		return $out;
	}

	public function cron_hooks() {
		$out = array();
		foreach ( (array) _get_cron_array() as $hooks ) {
			$out = array_merge( $out, array_keys( (array) $hooks ) );
		}
		return array_values( array_unique( $out ) );
	}

	public function unschedule_hook( $hook ) {
		wp_unschedule_hook( $hook );
	}
}
