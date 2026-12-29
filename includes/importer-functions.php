<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Convert Word table rows into normalized prayer-time records.
 *
 * @param array $rows DOCX table rows.
 *
 * @return array
 */
function mapt_parse_prayer_rows( $rows, $year = 2026 ) {

	$records = array();

	foreach ( $rows as $row ) {

		if ( count( $row ) < 13 ) {
			continue;
		}

		$weekday = preg_replace(
			'/\s+/',
			'',
			trim( $row[0] )
		);

		if ( ! preg_match( '/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)$/i', $weekday ) ) {
			continue;
		}

		$islamic_text = strtoupper(
			preg_replace(
				'/\s+/',
				'',
				trim( $row[1] )
			)
		);

		$date_text = preg_replace(
			'/\s+/',
			'',
			trim( $row[2] )
		);
