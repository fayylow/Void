<?php
$host = 'localhost';
$us = 'root';
$pw = '';
$db = 'latihan';

mysqli_report(MYSQLI_REPORT_OFF);
$koneksi = mysqli_connect($host, $us, $pw, $db);

if (!$koneksi) {
    http_response_code(500);
    die('Koneksi database gagal. Periksa konfigurasi MySQL.');
}