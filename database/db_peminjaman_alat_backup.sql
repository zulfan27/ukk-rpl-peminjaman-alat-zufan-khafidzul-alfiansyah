-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: db_peminjaman_alat
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `alat`
--

DROP TABLE IF EXISTS `alat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `alat` (
  `id_alat` int(11) NOT NULL AUTO_INCREMENT,
  `id_kategori` int(11) NOT NULL,
  `kode_alat` varchar(20) NOT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `foto_alat` varchar(255) DEFAULT NULL,
  `nama_alat` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `keterangan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_alat`),
  UNIQUE KEY `kode_alat` (`kode_alat`),
  UNIQUE KEY `uq_alat_barcode` (`barcode`),
  KEY `fk_alat_kategori` (`id_kategori`),
  KEY `idx_alat_nama` (`nama_alat`),
  CONSTRAINT `fk_alat_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `alat`
--

LOCK TABLES `alat` WRITE;
/*!40000 ALTER TABLE `alat` DISABLE KEYS */;
INSERT INTO `alat` VALUES (1,1,'ALT-001','ALT-001','a1010001a1010001a1010001a1010001.jpg','Laptop Praktik',10,'baik',NULL),(2,1,'ALT-002','ALT-002','a1020002a1020002a1020002a1020002.jpg','Mouse USB',15,'baik',NULL),(3,2,'ALT-003','ALT-003','a1030003a1030003a1030003a1030003.jpg','Router MikroTik',5,'baik',NULL),(4,2,'ALT-004','ALT-004','a1040004a1040004a1040004a1040004.jpg','Switch 8 Port',6,'baik',NULL),(5,2,'ALT-005','ALT-005','a1050005a1050005a1050005a1050005.jpg','Crimping Tool',6,'baik',NULL),(6,3,'ALT-006','ALT-006','a1060006a1060006a1060006a1060006.jpg','Multimeter Digital',6,'baik',NULL),(7,3,'ALT-007','ALT-007','a1070007a1070007a1070007a1070007.jpg','Solder Set',5,'rusak ringan',NULL),(8,4,'ALT-008','ALT-008','a1080008a1080008a1080008a1080008.jpg','Proyektor',3,'baik',NULL),(9,1,'ALT-009','8996001600269','a1090009a1090009a1090009a1090009.jpg','Keyboard USB',12,'baik','');
/*!40000 ALTER TABLE `alat` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_alat_bi_barcode
BEFORE INSERT ON alat
FOR EACH ROW
BEGIN
    IF NEW.barcode IS NULL OR NEW.barcode='' THEN
        SET NEW.barcode=NEW.kode_alat;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_alat_bu_cek_stok
BEFORE UPDATE ON alat
FOR EACH ROW
BEGIN
    IF NEW.stok < 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `inventaris_unit`
--

DROP TABLE IF EXISTS `inventaris_unit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventaris_unit` (
  `id_unit` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_alat` int(11) NOT NULL,
  `nomor_unit` int(10) unsigned NOT NULL,
  `id_unik` varchar(160) NOT NULL,
  `barcode_value` varchar(160) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_unit`),
  UNIQUE KEY `uq_inventaris_unit_nomor` (`id_alat`,`nomor_unit`),
  UNIQUE KEY `uq_inventaris_unit_id_unik` (`id_unik`),
  UNIQUE KEY `uq_inventaris_unit_barcode` (`barcode_value`),
  CONSTRAINT `fk_inventaris_unit_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=69 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventaris_unit`
--

LOCK TABLES `inventaris_unit` WRITE;
/*!40000 ALTER TABLE `inventaris_unit` DISABLE KEYS */;
INSERT INTO `inventaris_unit` VALUES (1,5,1,'SMKPKP01/2026/ALT-005/01','8990005000001','2026-12-01 14:05:37'),(2,5,2,'SMKPKP01/2026/ALT-005/02','8990005000002','2026-12-01 14:05:37'),(3,5,3,'SMKPKP01/2026/ALT-005/03','8990005000003','2026-12-01 14:05:37'),(4,5,4,'SMKPKP01/2026/ALT-005/04','8990005000004','2026-12-01 14:05:37'),(5,5,5,'SMKPKP01/2026/ALT-005/05','8990005000005','2026-12-01 14:05:37'),(6,5,6,'SMKPKP01/2026/ALT-005/06','8990005000006','2026-12-01 14:05:37'),(7,9,1,'SMKPKP01/2026/ALT-009/01','8990009000001','2026-12-01 14:05:37'),(8,9,2,'SMKPKP01/2026/ALT-009/02','8990009000002','2026-12-01 14:05:37'),(9,9,3,'SMKPKP01/2026/ALT-009/03','8990009000003','2026-12-01 14:05:37'),(10,9,4,'SMKPKP01/2026/ALT-009/04','8990009000004','2026-12-01 14:05:37'),(11,9,5,'SMKPKP01/2026/ALT-009/05','8990009000005','2026-12-01 14:05:37'),(12,9,6,'SMKPKP01/2026/ALT-009/06','8990009000006','2026-12-01 14:05:37'),(13,9,7,'SMKPKP01/2026/ALT-009/07','8990009000007','2026-12-01 14:05:37'),(14,9,8,'SMKPKP01/2026/ALT-009/08','8990009000008','2026-12-01 14:05:37'),(15,9,9,'SMKPKP01/2026/ALT-009/09','8990009000009','2026-12-01 14:05:37'),(16,9,10,'SMKPKP01/2026/ALT-009/10','8990009000010','2026-12-01 14:05:37'),(17,9,11,'SMKPKP01/2026/ALT-009/11','8990009000011','2026-12-01 14:05:37'),(18,9,12,'SMKPKP01/2026/ALT-009/12','8990009000012','2026-12-01 14:05:37'),(19,1,1,'SMKPKP01/2026/ALT-001/01','8990001000001','2026-12-01 14:05:37'),(20,1,2,'SMKPKP01/2026/ALT-001/02','8990001000002','2026-12-01 14:05:37'),(21,1,3,'SMKPKP01/2026/ALT-001/03','8990001000003','2026-12-01 14:05:37'),(22,1,4,'SMKPKP01/2026/ALT-001/04','8990001000004','2026-12-01 14:05:37'),(23,1,5,'SMKPKP01/2026/ALT-001/05','8990001000005','2026-12-01 14:05:37'),(24,1,6,'SMKPKP01/2026/ALT-001/06','8990001000006','2026-12-01 14:05:37'),(25,1,7,'SMKPKP01/2026/ALT-001/07','8990001000007','2026-12-01 14:05:37'),(26,1,8,'SMKPKP01/2026/ALT-001/08','8990001000008','2026-12-01 14:05:37'),(27,1,9,'SMKPKP01/2026/ALT-001/09','8990001000009','2026-12-01 14:05:37'),(28,1,10,'SMKPKP01/2026/ALT-001/10','8990001000010','2026-12-01 14:05:37'),(29,2,1,'SMKPKP01/2026/ALT-002/01','8990002000001','2026-12-01 14:05:37'),(30,2,2,'SMKPKP01/2026/ALT-002/02','8990002000002','2026-12-01 14:05:37'),(31,2,3,'SMKPKP01/2026/ALT-002/03','8990002000003','2026-12-01 14:05:37'),(32,2,4,'SMKPKP01/2026/ALT-002/04','8990002000004','2026-12-01 14:05:37'),(33,2,5,'SMKPKP01/2026/ALT-002/05','8990002000005','2026-12-01 14:05:37'),(34,2,6,'SMKPKP01/2026/ALT-002/06','8990002000006','2026-12-01 14:05:37'),(35,2,7,'SMKPKP01/2026/ALT-002/07','8990002000007','2026-12-01 14:05:37'),(36,2,8,'SMKPKP01/2026/ALT-002/08','8990002000008','2026-12-01 14:05:37'),(37,2,9,'SMKPKP01/2026/ALT-002/09','8990002000009','2026-12-01 14:05:37'),(38,2,10,'SMKPKP01/2026/ALT-002/10','8990002000010','2026-12-01 14:05:37'),(39,2,11,'SMKPKP01/2026/ALT-002/11','8990002000011','2026-12-01 14:05:37'),(40,2,12,'SMKPKP01/2026/ALT-002/12','8990002000012','2026-12-01 14:05:37'),(41,2,13,'SMKPKP01/2026/ALT-002/13','8990002000013','2026-12-01 14:05:37'),(42,2,14,'SMKPKP01/2026/ALT-002/14','8990002000014','2026-12-01 14:05:37'),(43,2,15,'SMKPKP01/2026/ALT-002/15','8990002000015','2026-12-01 14:05:37'),(44,6,1,'SMKPKP01/2026/ALT-006/01','8990006000001','2026-12-01 14:05:37'),(45,6,2,'SMKPKP01/2026/ALT-006/02','8990006000002','2026-12-01 14:05:37'),(46,6,3,'SMKPKP01/2026/ALT-006/03','8990006000003','2026-12-01 14:05:37'),(47,6,4,'SMKPKP01/2026/ALT-006/04','8990006000004','2026-12-01 14:05:37'),(48,6,5,'SMKPKP01/2026/ALT-006/05','8990006000005','2026-12-01 14:05:37'),(49,6,6,'SMKPKP01/2026/ALT-006/06','8990006000006','2026-12-01 14:05:37'),(50,8,1,'SMKPKP01/2026/ALT-008/01','8990008000001','2026-12-01 14:05:37'),(51,8,2,'SMKPKP01/2026/ALT-008/02','8990008000002','2026-12-01 14:05:37'),(52,8,3,'SMKPKP01/2026/ALT-008/03','8990008000003','2026-12-01 14:05:37'),(53,3,1,'SMKPKP01/2026/ALT-003/01','8990003000001','2026-12-01 14:05:37'),(54,3,2,'SMKPKP01/2026/ALT-003/02','8990003000002','2026-12-01 14:05:37'),(55,3,3,'SMKPKP01/2026/ALT-003/03','8990003000003','2026-12-01 14:05:37'),(56,3,4,'SMKPKP01/2026/ALT-003/04','8990003000004','2026-12-01 14:05:37'),(57,3,5,'SMKPKP01/2026/ALT-003/05','8990003000005','2026-12-01 14:05:37'),(58,7,1,'SMKPKP01/2026/ALT-007/01','8990007000001','2026-12-01 14:05:37'),(59,7,2,'SMKPKP01/2026/ALT-007/02','8990007000002','2026-12-01 14:05:37'),(60,7,3,'SMKPKP01/2026/ALT-007/03','8990007000003','2026-12-01 14:05:37'),(61,7,4,'SMKPKP01/2026/ALT-007/04','8990007000004','2026-12-01 14:05:37'),(62,7,5,'SMKPKP01/2026/ALT-007/05','8990007000005','2026-12-01 14:05:37'),(63,4,1,'SMKPKP01/2026/ALT-004/01','8990004000001','2026-12-01 14:05:37'),(64,4,2,'SMKPKP01/2026/ALT-004/02','8990004000002','2026-12-01 14:05:37'),(65,4,3,'SMKPKP01/2026/ALT-004/03','8990004000003','2026-12-01 14:05:37'),(66,4,4,'SMKPKP01/2026/ALT-004/04','8990004000004','2026-12-01 14:05:37'),(67,4,5,'SMKPKP01/2026/ALT-004/05','8990004000005','2026-12-01 14:05:37'),(68,4,6,'SMKPKP01/2026/ALT-004/06','8990004000006','2026-12-01 14:05:37');
/*!40000 ALTER TABLE `inventaris_unit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kategori`
--

DROP TABLE IF EXISTS `kategori`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `nama_kategori` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kategori`
--

LOCK TABLES `kategori` WRITE;
/*!40000 ALTER TABLE `kategori` DISABLE KEYS */;
INSERT INTO `kategori` VALUES (1,'Komputer',NULL),(2,'Jaringan',NULL),(3,'Elektronika',NULL),(4,'Presentasi',NULL);
/*!40000 ALTER TABLE `kategori` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `log_aktivitas`
--

DROP TABLE IF EXISTS `log_aktivitas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `fk_log_user` (`id_user`),
  KEY `idx_log_waktu` (`waktu`),
  CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=34 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `log_aktivitas`
--

LOCK TABLES `log_aktivitas` WRITE;
/*!40000 ALTER TABLE `log_aktivitas` DISABLE KEYS */;
INSERT INTO `log_aktivitas` VALUES (1,4,'PENGAJUAN PEMINJAMAN','Peminjaman ID 1, jumlah 2','2026-11-30 02:57:13'),(2,2,'STATUS DISETUJUI','Status berubah dari menunggu menjadi disetujui','2026-11-30 02:57:13'),(3,2,'STATUS DIKEMBALIKAN','Status berubah dari disetujui menjadi dikembalikan','2026-11-30 02:57:13'),(4,3,'PENGAJUAN PEMINJAMAN','Peminjaman ID 2, jumlah 5','2026-11-30 02:57:13'),(5,2,'STATUS DITOLAK','Status berubah dari menunggu menjadi ditolak','2026-11-30 02:57:13'),(6,3,'PENGAJUAN PEMINJAMAN','Peminjaman ID 3, jumlah 1','2026-11-30 02:57:13'),(7,3,'PENGAJUAN PEMINJAMAN','Peminjaman ID 4, jumlah 1','2026-11-30 02:57:13'),(8,3,'PENGAJUAN PEMINJAMAN','Peminjaman ID 5, jumlah 1','2026-11-30 02:57:13'),(9,4,'PENGAJUAN PEMINJAMAN','Peminjaman ID 6, jumlah 2','2026-11-30 03:46:00'),(10,NULL,'PENGAJUAN PEMINJAMAN','Peminjaman ID 7, jumlah 2','2026-11-30 04:57:21'),(25,1,'Memperbarui alat','ID alat: 9','2026-11-30 05:58:46'),(26,1,'Memperbarui alat','ID alat: 9','2026-11-30 05:58:46'),(27,1,'Memperbarui alat','ID alat: 9','2026-11-30 05:59:00'),(33,1,'Mencetak label inventaris','6 identitas unit aset','2026-12-01 23:56:14');
/*!40000 ALTER TABLE `log_aktivitas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `peminjaman`
--

DROP TABLE IF EXISTS `peminjaman`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `id_alat` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_peminjaman`),
  KEY `fk_pinjam_user` (`id_user`),
  KEY `fk_pinjam_alat` (`id_alat`),
  KEY `fk_pinjam_petugas` (`id_petugas`),
  KEY `idx_peminjaman_status` (`status`),
  CONSTRAINT `fk_pinjam_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pinjam_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pinjam_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  CONSTRAINT `chk_pinjam_jumlah` CHECK (`jumlah` > 0),
  CONSTRAINT `chk_pinjam_tanggal` CHECK (`tgl_kembali_rencana` >= `tgl_pinjam`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `peminjaman`
--

LOCK TABLES `peminjaman` WRITE;
/*!40000 ALTER TABLE `peminjaman` DISABLE KEYS */;
INSERT INTO `peminjaman` VALUES (1,4,3,2,2,'2026-11-30 09:57:13','2026-11-30','2026-12-02','dikembalikan',NULL),(2,3,8,2,5,'2026-11-30 09:57:13','2026-11-30','2026-12-02','ditolak','Stok tidak mencukupi'),(3,3,1,NULL,1,'2026-11-30 09:57:13','2026-11-30','2026-12-03','menunggu',NULL),(4,3,2,NULL,1,'2026-11-30 09:57:13','2026-11-30','2026-12-03','menunggu',NULL),(5,3,4,NULL,1,'2026-11-30 09:57:13','2026-11-30','2026-12-03','menunggu',NULL),(6,4,3,NULL,2,'2026-11-30 10:46:00','2026-03-10','2026-03-12','menunggu',NULL);
/*!40000 ALTER TABLE `peminjaman` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_peminjaman_ai_log
AFTER INSERT ON peminjaman
FOR EACH ROW
BEGIN
    INSERT INTO log_aktivitas(id_user,aktivitas,keterangan)
    VALUES(
        NEW.id_user,
        'PENGAJUAN PEMINJAMAN',
        CONCAT('Peminjaman ID ',NEW.id_peminjaman,
               ', jumlah ',NEW.jumlah)
    );
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_peminjaman_au_log
AFTER UPDATE ON peminjaman
FOR EACH ROW
BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO log_aktivitas(id_user,aktivitas,keterangan)
        VALUES(
            COALESCE(NEW.id_petugas,NEW.id_user),
            CONCAT('STATUS ',UPPER(NEW.status)),
            CONCAT('Status berubah dari ',
                   OLD.status,' menjadi ',NEW.status)
        );
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `pengembalian`
--

DROP TABLE IF EXISTS `pengembalian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_pengembalian`),
  UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  KEY `fk_kembali_petugas` (`id_petugas`),
  CONSTRAINT `fk_kembali_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  CONSTRAINT `fk_kembali_pinjam` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengembalian`
--

LOCK TABLES `pengembalian` WRITE;
/*!40000 ALTER TABLE `pengembalian` DISABLE KEYS */;
INSERT INTO `pengembalian` VALUES (1,1,2,'2026-12-06','baik',4,16000.00,NULL);
/*!40000 ALTER TABLE `pengembalian` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_pengembalian_ai
AFTER INSERT ON pengembalian
FOR EACH ROW
BEGIN
    DECLARE v_id_alat INT;
    DECLARE v_jumlah INT;

    SELECT id_alat,jumlah
    INTO v_id_alat,v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = NEW.id_peminjaman;

    UPDATE alat
    SET stok = stok + v_jumlah
    WHERE id_alat = v_id_alat;

    UPDATE peminjaman
    SET status = 'dikembalikan'
    WHERE id_peminjaman = NEW.id_peminjaman;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Admin','admin','$2y$10$pc/rUwDAmo3t9QXBMlM2BeyM/4BQTy37fR7J7GZ3St71Hdep.U4UG','admin','081200000001','aktif','2026-11-30 02:55:04'),(2,'Budi Petugas','petugas1','$2y$10$3N9H20WfzAGZaC4Ou5HNJeLg2C.hrcofHEFRDE1Cmr4kZoHj7CBHW','petugas','081200000002','aktif','2026-11-30 02:55:04'),(3,'Siti Aminah','siswa1','$2y$10$rSqbV8rXJFnpWrkKTAV14e16nndypHBdXCKrRWzpEK4JKenh1iyAm','peminjam','081200000003','aktif','2026-11-30 02:55:04'),(4,'Andi Pratama','siswa2','$2y$10$rSqbV8rXJFnpWrkKTAV14e16nndypHBdXCKrRWzpEK4JKenh1iyAm','peminjam','081200000004','aktif','2026-11-30 02:55:04');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `v_inventaris_alat`
--

DROP TABLE IF EXISTS `v_inventaris_alat`;
/*!50001 DROP VIEW IF EXISTS `v_inventaris_alat`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_inventaris_alat` AS SELECT
 1 AS `id_alat`,
  1 AS `kode_alat`,
  1 AS `barcode`,
  1 AS `nama_alat`,
  1 AS `nama_kategori`,
  1 AS `kondisi`,
  1 AS `stok_tersedia`,
  1 AS `sedang_dipinjam`,
  1 AS `total_aset` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_laporan_peminjaman`
--

DROP TABLE IF EXISTS `v_laporan_peminjaman`;
/*!50001 DROP VIEW IF EXISTS `v_laporan_peminjaman`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_laporan_peminjaman` AS SELECT
 1 AS `id_peminjaman`,
  1 AS `peminjam`,
  1 AS `nama_alat`,
  1 AS `nama_kategori`,
  1 AS `jumlah`,
  1 AS `tgl_pinjam`,
  1 AS `tgl_kembali_rencana`,
  1 AS `tgl_kembali`,
  1 AS `denda`,
  1 AS `status` */;
SET character_set_client = @saved_cs_client;

--
-- Dumping routines for database 'db_peminjaman_alat'
--
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `fn_hitung_denda` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda`(p_rencana DATE,
    p_kembali DATE,
    p_jumlah INT
) RETURNS decimal(10,2)
    DETERMINISTIC
BEGIN
    DECLARE v_hari INT;

    SET v_hari = DATEDIFF(p_kembali,p_rencana);

    IF v_hari > 0 THEN
        RETURN v_hari * p_jumlah * 2000;
    ELSE
        RETURN 0;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP FUNCTION IF EXISTS `fn_pinjam_aktif` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif`(p_id_user INT
) RETURNS int(11)
    READS SQL DATA
BEGIN
    DECLARE v_jumlah INT;

    SELECT COUNT(*)
    INTO v_jumlah
    FROM peminjaman
    WHERE id_user = p_id_user
    AND status IN ('menunggu','disetujui');

    RETURN v_jumlah;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_ajukan_peminjaman` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman`(
    IN p_id_user INT,
    IN p_id_alat INT,
    IN p_jumlah INT,
    IN p_tgl_pinjam DATE,
    IN p_tgl_kembali DATE
)
BEGIN
    IF fn_pinjam_aktif(p_id_user) >= 3 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Maksimal 3 peminjaman aktif';
    ELSE
        INSERT INTO peminjaman (
            id_user,id_alat,jumlah,
            tgl_pinjam,tgl_kembali_rencana
        )
        VALUES (
            p_id_user,p_id_alat,p_jumlah,
            p_tgl_pinjam,p_tgl_kembali
        );

        SELECT LAST_INSERT_ID() AS id_peminjaman;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_proses_pengembalian` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT,
    IN p_tgl_kembali DATE,
    IN p_kondisi VARCHAR(20)
)
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_rencana DATE;
    DECLARE v_jumlah INT;
    DECLARE v_hari INT;
    DECLARE v_denda DECIMAL(10,2);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT status,tgl_kembali_rencana,jumlah
    INTO v_status,v_rencana,v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman belum disetujui';
    END IF;

    SET v_hari = GREATEST(DATEDIFF(p_tgl_kembali,v_rencana),0);

    SET v_denda = fn_hitung_denda(
        v_rencana,p_tgl_kembali,v_jumlah
    );

    INSERT INTO pengembalian (
        id_peminjaman,id_petugas,tgl_kembali,
        kondisi_kembali,hari_terlambat,denda
    )
    VALUES (
        p_id_peminjaman,p_id_petugas,p_tgl_kembali,
        p_kondisi,v_hari,v_denda
    );

    COMMIT;

    SELECT v_hari AS hari_terlambat,
           v_denda AS denda;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_setujui_peminjaman` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT
)
BEGIN
    DECLARE v_status VARCHAR(20);
    DECLARE v_id_alat INT;
    DECLARE v_jumlah INT;
    DECLARE v_stok INT;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT status,id_alat,jumlah
    INTO v_status,v_id_alat,v_jumlah
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status <> 'menunggu' THEN
        ROLLBACK;
        SELECT 'GAGAL: Status bukan menunggu' AS pesan;
    ELSE
        SELECT stok INTO v_stok
        FROM alat
        WHERE id_alat = v_id_alat
        FOR UPDATE;

        IF v_stok < v_jumlah THEN
            ROLLBACK;
            SELECT 'GAGAL: Stok tidak mencukupi' AS pesan;
        ELSE
            UPDATE alat
            SET stok = stok - v_jumlah
            WHERE id_alat = v_id_alat;

            UPDATE peminjaman
            SET status = 'disetujui',
                id_petugas = p_id_petugas
            WHERE id_peminjaman = p_id_peminjaman;

            COMMIT;
            SELECT 'BERHASIL DISETUJUI' AS pesan;
        END IF;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
/*!50003 DROP PROCEDURE IF EXISTS `sp_tolak_peminjaman` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman`(
    IN p_id_peminjaman INT,
    IN p_id_petugas INT,
    IN p_catatan VARCHAR(255)
)
BEGIN
    UPDATE peminjaman
    SET status = 'ditolak',
        id_petugas = p_id_petugas,
        catatan = p_catatan
    WHERE id_peminjaman = p_id_peminjaman
    AND status = 'menunggu';

    IF ROW_COUNT() > 0 THEN
        SELECT 'Peminjaman ditolak' AS pesan;
    ELSE
        SELECT 'GAGAL: Data tidak ditemukan atau bukan menunggu' AS pesan;
    END IF;
END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Final view structure for view `v_inventaris_alat`
--

/*!50001 DROP VIEW IF EXISTS `v_inventaris_alat`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_inventaris_alat` AS select `a`.`id_alat` AS `id_alat`,`a`.`kode_alat` AS `kode_alat`,`a`.`barcode` AS `barcode`,`a`.`nama_alat` AS `nama_alat`,`k`.`nama_kategori` AS `nama_kategori`,`a`.`kondisi` AS `kondisi`,`a`.`stok` AS `stok_tersedia`,coalesce(sum(case when `p`.`status` = 'disetujui' then `p`.`jumlah` else 0 end),0) AS `sedang_dipinjam`,`a`.`stok` + coalesce(sum(case when `p`.`status` = 'disetujui' then `p`.`jumlah` else 0 end),0) AS `total_aset` from ((`alat` `a` join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) left join `peminjaman` `p` on(`a`.`id_alat` = `p`.`id_alat`)) group by `a`.`id_alat`,`a`.`kode_alat`,`a`.`barcode`,`a`.`nama_alat`,`k`.`nama_kategori`,`a`.`kondisi`,`a`.`stok` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_laporan_peminjaman`
--

/*!50001 DROP VIEW IF EXISTS `v_laporan_peminjaman`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_laporan_peminjaman` AS select `p`.`id_peminjaman` AS `id_peminjaman`,`u`.`nama_lengkap` AS `peminjam`,`a`.`nama_alat` AS `nama_alat`,`k`.`nama_kategori` AS `nama_kategori`,`p`.`jumlah` AS `jumlah`,`p`.`tgl_pinjam` AS `tgl_pinjam`,`p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`,`pg`.`tgl_kembali` AS `tgl_kembali`,coalesce(`pg`.`denda`,0) AS `denda`,`p`.`status` AS `status` from ((((`peminjaman` `p` join `users` `u` on(`p`.`id_user` = `u`.`id_user`)) join `alat` `a` on(`p`.`id_alat` = `a`.`id_alat`)) join `kategori` `k` on(`a`.`id_kategori` = `k`.`id_kategori`)) left join `pengembalian` `pg` on(`p`.`id_peminjaman` = `pg`.`id_peminjaman`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-02  7:42:11
