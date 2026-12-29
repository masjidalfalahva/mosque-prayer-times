<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read a DOCX file and return all table rows as arrays of cell text.
 *
 * @param string $file_path Absolute path to the uploaded DOCX file.
 *
 * @return array|WP_Error
 */
function mapt_read_docx_table_rows( $file_path ) {

	if ( ! file_exists( $file_path ) ) {
		return new WP_Error(
			'mapt_missing_docx',
			'The uploaded Word document could not be found.'
		);
	}

	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error(
			'mapt_zip_missing',
			'Your server does not have the PHP ZipArchive extension enabled.'
		);
	}

	$zip = new ZipArchive();

	$opened = $zip->open( $file_path );

	if ( true !== $opened ) {
		return new WP_Error(
			'mapt_docx_open_failed',
			'The Word document could not be opened.'
		);
	}

	$document_xml = $zip->getFromName( 'word/document.xml' );

	$zip->close();

	if ( false === $document_xml ) {
		return new WP_Error(
			'mapt_document_xml_missing',
