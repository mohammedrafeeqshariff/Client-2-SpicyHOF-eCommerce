<?php
namespace Pay4All\Form;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Deactivator {

	public static function deactivate() : void {
		flush_rewrite_rules();
	}
}
