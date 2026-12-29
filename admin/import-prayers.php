<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mapt_import_page() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.' ); }
    $year = (int) current_time( 'Y' ) + 1;
    $message = ''; $error = '';
    if ( isset( $_POST['mapt_import_submit'] ) ) {
        check_admin_referer( 'mapt_import_schedule_action', 'mapt_import_schedule_nonce' );
        $year = isset( $_POST['mapt_year'] ) && is_string( $_POST['mapt_year'] ) ? (int) $_POST['mapt_year'] : 0;
        $file = isset( $_FILES['mapt_schedule_file'] ) ? $_FILES['mapt_schedule_file'] : array();
        if ( $year < 2000 || $year > 2100 ) {
            $error = 'Choose a valid schedule year.';
        } elseif ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) || strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) !== 'docx' ) {
            $error = 'Please upload a valid .docx Word document.';
        } else {
            require_once MAPT_PLUGIN_DIR . 'includes/docx-importer.php';
            require_once MAPT_PLUGIN_DIR . 'includes/importer-functions.php';
            $rows = mapt_read_docx_table_rows( $file['tmp_name'] );
            if ( is_wp_error( $rows ) ) {
                $error = $rows->get_error_message();
            } else {
                $records = mapt_parse_prayer_rows( $rows, $year );
                $schedules = mapt_parse_jummah_schedules( $rows, $year );
                $dates = array_column( $records, 'prayer_date' );
                sort( $dates );
                $expected = array(); $fridays = array();
                for ( $day = new DateTimeImmutable( "$year-01-01" ); $day->format( 'Y' ) === (string) $year; $day = $day->modify( '+1 day' ) ) {
                    $expected[] = $day->format( 'Y-m-d' );
                    if ( $day->format( 'N' ) === '5' ) { $fridays[] = $day; }
                }
                if ( $dates !== $expected ) {
                    $error = sprintf( 'Expected %d unique daily dates for %d; recognized %d records. Check the document and selected year. Nothing saved.', count( $expected ), $year, count( $records ) );
                }
                foreach ( $fridays as $friday ) {
                    if ( $error ) { break; }
                    $covered = false;
                    foreach ( $schedules as $schedule ) {
                        if ( (int) $schedule['month'] === (int) $friday->format( 'n' ) && (int) $schedule['start_day'] <= (int) $friday->format( 'j' ) && ! empty( $schedule['jummah1'] ) && ! empty( $schedule['jummah2'] ) && ! empty( $schedule['jummah3'] ) ) { $covered = true; }
                    }
                    if ( ! $covered ) { $error = 'Missing Jumu\'ah schedule for ' . $friday->format( 'Y-m-d' ) . '. Nothing saved.'; }
                }
                if ( ! $error ) {
                    global $wpdb;
                    if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
                        $error = 'Could not start database transaction. Nothing saved.';
                    } else {
