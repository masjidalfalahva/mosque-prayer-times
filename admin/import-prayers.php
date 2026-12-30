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
                        $daily = mapt_save_prayer_records( $records );
                        $jummah = $daily['errors'] ? array( 'errors' => 1 ) : mapt_save_jummah_schedules( $schedules, $year );
                        if ( $daily['errors'] || $jummah['errors'] || false === $wpdb->query( 'COMMIT' ) ) {
                            $wpdb->query( 'ROLLBACK' );
                            $error = 'Database import failed. Rollback requested. Check the database before retrying.';
                        } else {
                            $message = sprintf( 'Import complete for %d! %d daily records recognized. Added: %d. Updated: %d. Jumu\'ah schedules: %d. Fridays covered: %d. Errors: 0.', $year, count( $records ), $daily['added'], $daily['updated'], count( $schedules ), count( $fridays ) );
                        }
                    }
                }
            }
        }
    }
    ?>
    <div class="wrap">
        <h1>Import Prayer Schedule</h1>
        <p>Upload the annual Masjid Al-Falah prayer schedule in .docx format.</p>
        <?php if ( $message ) : ?><div class="notice notice-success"><p><?php echo esc_html( $message ); ?></p></div><?php endif; ?>
        <?php if ( $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
        <div class="card" style="max-width:700px;padding:24px;margin-top:20px;">
        <h2>Upload Word Schedule</h2>
        <form method="post" enctype="multipart/form-data">
            <?php wp_nonce_field( 'mapt_import_schedule_action', 'mapt_import_schedule_nonce' ); ?>
            <table class="form-table">
                <tr><th scope="row"><label for="mapt_year">Schedule Year</label></th><td><input type="number" id="mapt_year" name="mapt_year" min="2000" max="2100" step="1" value="<?php echo esc_attr( $year ); ?>" required><p class="description">Choose the year printed on the document. Existing records for that year may be updated; other years are not changed.</p></td></tr>
                <tr><th scope="row"><label for="mapt_schedule_file">Word document</label></th><td><input type="file" id="mapt_schedule_file" name="mapt_schedule_file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></td></tr>
            </table>
            <?php submit_button( 'Import Schedule', 'primary', 'mapt_import_submit' ); ?>
        </form></div>
    </div>
    <?php
}
