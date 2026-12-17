<?php
/**
 * File koneksi.php
 * Menghubungkan PHP dengan database MySQL menggunakan MySQLi Object-Oriented
 */
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "db_kacamata_ranking";

// Membuat koneksi
$conn = new mysqli($servername, $username, $password, $dbname);

// Cek koneksi
if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error);
}

// Set charset agar mendukung karakter UTF-8
$conn->set_charset("utf8mb4");

// Helper function untuk format Rupiah
function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}
?>