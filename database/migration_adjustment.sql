-- ==========================================================
-- SCRIPT MIGRASI & PENYESUAIAN PBD (PROJEK CORE-FLOW STORE)
-- Versi: Native AUTO_INCREMENT (Tanpa Trigger BEFORE INSERT)
-- Jalankan skrip ini di HeidiSQL / MySQL Workbench
-- ==========================================================

USE uts_pbd_026;

-- 1. Tambah kolom 'sisa' di tabel detail_pengadaan jika belum ada
DROP PROCEDURE IF EXISTS sp_migrate_add_sisa_column;
DELIMITER $$
CREATE PROCEDURE sp_migrate_add_sisa_column()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = 'uts_pbd_026' 
          AND TABLE_NAME = 'detail_pengadaan' 
          AND COLUMN_NAME = 'sisa'
    ) THEN
        ALTER TABLE detail_pengadaan ADD COLUMN sisa INT NOT NULL DEFAULT 0 AFTER sub_total;
        UPDATE detail_pengadaan SET sisa = jumlah WHERE sisa = 0;
    END IF;
END$$
DELIMITER ;

CALL sp_migrate_add_sisa_column();
DROP PROCEDURE IF EXISTS sp_migrate_add_sisa_column;

-- 2. Terapkan Native AUTO_INCREMENT pada seluruh Primary Key
-- (Matikan Foreign Key Checks sementara agar InnoDB mengizinkan perubahan kolom relasi)
SET FOREIGN_KEY_CHECKS = 0;

ALTER TABLE satuan MODIFY idsatuan INT AUTO_INCREMENT;
ALTER TABLE vendor MODIFY idvendor INT AUTO_INCREMENT;
ALTER TABLE role MODIFY idrole INT AUTO_INCREMENT;
ALTER TABLE user MODIFY iduser INT AUTO_INCREMENT;
ALTER TABLE barang MODIFY idbarang INT AUTO_INCREMENT;
ALTER TABLE kartu_stok MODIFY idkartu_stok INT AUTO_INCREMENT;
ALTER TABLE margin_penjualan MODIFY idmargin_penjualan INT AUTO_INCREMENT;

ALTER TABLE pengadaan MODIFY idpengadaan BIGINT AUTO_INCREMENT;
ALTER TABLE detail_pengadaan MODIFY iddetail_pengadaan BIGINT AUTO_INCREMENT;
ALTER TABLE penerimaan MODIFY idpenerimaan BIGINT AUTO_INCREMENT;
ALTER TABLE detail_penerimaan MODIFY iddetail_penerimaan BIGINT AUTO_INCREMENT;
ALTER TABLE penjualan MODIFY idpenjualan INT AUTO_INCREMENT;
ALTER TABLE detail_penjualan MODIFY iddetail_penjualan BIGINT AUTO_INCREMENT;
ALTER TABLE retur MODIFY idretur BIGINT AUTO_INCREMENT;
ALTER TABLE detail_retur MODIFY iddetail_retur INT AUTO_INCREMENT;

-- 2b. Sinkronkan counter AUTO_INCREMENT ke MAX(id) + 1 agar tidak bentrok (Error 1062)
DROP PROCEDURE IF EXISTS sp_sync_auto_increment;
DELIMITER $$
CREATE PROCEDURE sp_sync_auto_increment(IN p_table VARCHAR(64), IN p_pk VARCHAR(64))
BEGIN
    SET @sql_max = CONCAT('SELECT IFNULL(MAX(`', p_pk, '`), 0) + 1 INTO @next_ai FROM `', p_table, '`');
    PREPARE stmt_max FROM @sql_max;
    EXECUTE stmt_max;
    DEALLOCATE PREPARE stmt_max;

    SET @sql_ai = CONCAT('ALTER TABLE `', p_table, '` AUTO_INCREMENT = ', @next_ai);
    PREPARE stmt_ai FROM @sql_ai;
    EXECUTE stmt_ai;
    DEALLOCATE PREPARE stmt_ai;
END$$
DELIMITER ;

CALL sp_sync_auto_increment('satuan', 'idsatuan');
CALL sp_sync_auto_increment('vendor', 'idvendor');
CALL sp_sync_auto_increment('role', 'idrole');
CALL sp_sync_auto_increment('user', 'iduser');
CALL sp_sync_auto_increment('barang', 'idbarang');
CALL sp_sync_auto_increment('kartu_stok', 'idkartu_stok');
CALL sp_sync_auto_increment('margin_penjualan', 'idmargin_penjualan');
CALL sp_sync_auto_increment('pengadaan', 'idpengadaan');
CALL sp_sync_auto_increment('detail_pengadaan', 'iddetail_pengadaan');
CALL sp_sync_auto_increment('penerimaan', 'idpenerimaan');
CALL sp_sync_auto_increment('detail_penerimaan', 'iddetail_penerimaan');
CALL sp_sync_auto_increment('retur', 'idretur');
CALL sp_sync_auto_increment('detail_retur', 'iddetail_retur');
CALL sp_sync_auto_increment('penjualan', 'idpenjualan');
CALL sp_sync_auto_increment('detail_penjualan', 'iddetail_penjualan');

DROP PROCEDURE IF EXISTS sp_sync_auto_increment;

SET FOREIGN_KEY_CHECKS = 1;

-- 3. Hapus seluruh Trigger BEFORE INSERT (karena digantikan oleh native AUTO_INCREMENT)
DROP TRIGGER IF EXISTS trg_pengadaan_before_insert;
DROP TRIGGER IF EXISTS trg_detail_pengadaan_before_insert;
DROP TRIGGER IF EXISTS trg_penerimaan_before_insert;
DROP TRIGGER IF EXISTS trg_detail_penerimaan_before_insert;
DROP TRIGGER IF EXISTS trg_penjualan_before_insert;
DROP TRIGGER IF EXISTS trg_detail_penjualan_before_insert;

-- 4. Hapus trigger lama sebelum membuat ulang
DROP TRIGGER IF EXISTS trg_detail_pengadaan_after_insert;
DROP TRIGGER IF EXISTS trg_kartu_stok_penerimaan;
DROP TRIGGER IF EXISTS trg_detail_penjualan_after_insert;
DROP TRIGGER IF EXISTS trg_kartu_stok_penjualan;
DROP TRIGGER IF EXISTS trg_kartu_stok_retur;

-- ==========================================================
-- 5. TRIGGER AFTER INSERT (Murni Logika Bisnis & Mutasi Stok)
-- ==========================================================

-- A. Trigger Detail Pengadaan: Hitung akumulasi subtotal, PPN, dan total ke header
DELIMITER $$
CREATE TRIGGER trg_detail_pengadaan_after_insert
AFTER INSERT ON detail_pengadaan
FOR EACH ROW
BEGIN
	DECLARE v_subtotal INT;
	DECLARE v_ppn INT;
	DECLARE v_total INT;

	SELECT IFNULL(SUM(sub_total), 0) INTO v_subtotal
	FROM detail_pengadaan
	WHERE idpengadaan = NEW.idpengadaan;

	SET v_ppn = fn_hitung_ppn(v_subtotal);
	SET v_total = v_subtotal + v_ppn;

	UPDATE pengadaan
	SET subtotal_nilai = v_subtotal,
	    ppn = v_ppn,
	    total_nilai = v_total
	WHERE idpengadaan = NEW.idpengadaan;
END$$
DELIMITER ;

-- B. Trigger Penerimaan: Mutasi Masuk Kartu Stok, Pengurangan Sisa Parsial, Update Status PO, dan Update Harga Master Barang
DELIMITER $$
CREATE TRIGGER trg_kartu_stok_penerimaan
AFTER INSERT ON detail_penerimaan
FOR EACH ROW
BEGIN
	DECLARE stok_lama INT;
	DECLARE stok_baru INT;
	DECLARE v_idpengadaan BIGINT;
	DECLARE v_sisa_total INT;

	SET stok_lama = fn_cek_stok(NEW.barang_idbarang);
	SET stok_baru = stok_lama + NEW.jumlah_terima;

	INSERT INTO kartu_stok (jenis_transaksi, masuk, keluar, stock, created_at, idtransaksi, idbarang)
	VALUES ('M', NEW.jumlah_terima, 0, stok_baru, NOW(), NEW.idpenerimaan, NEW.barang_idbarang);

	SELECT idpengadaan INTO v_idpengadaan FROM penerimaan WHERE idpenerimaan = NEW.idpenerimaan;

	IF v_idpengadaan IS NOT NULL THEN
		UPDATE detail_pengadaan
		SET sisa = GREATEST(0, sisa - NEW.jumlah_terima)
		WHERE idpengadaan = v_idpengadaan AND idbarang = NEW.barang_idbarang;

		SELECT IFNULL(SUM(sisa), 0) INTO v_sisa_total
		FROM detail_pengadaan
		WHERE idpengadaan = v_idpengadaan;

		IF v_sisa_total = 0 THEN
			UPDATE pengadaan SET status = 'S' WHERE idpengadaan = v_idpengadaan;
		END IF;
	END IF;

	IF NEW.harga_satuan_terima > 0 THEN
		UPDATE barang
		SET harga = NEW.harga_satuan_terima
		WHERE idbarang = NEW.barang_idbarang;
	END IF;
END$$
DELIMITER ;

-- C. Trigger Detail Penjualan: Hitung akumulasi subtotal kasir + margin + PPN ke header
DELIMITER $$
CREATE TRIGGER trg_detail_penjualan_after_insert
AFTER INSERT ON detail_penjualan
FOR EACH ROW
BEGIN
	DECLARE v_subtotal INT;
	DECLARE v_persen DOUBLE;
	DECLARE v_margin INT;
	DECLARE v_subtotal_margin INT;
	DECLARE v_ppn INT;
	DECLARE v_total INT;

	SELECT IFNULL(SUM(subtotal), 0) INTO v_subtotal
	FROM detail_penjualan
	WHERE penjualan_idpenjualan = NEW.penjualan_idpenjualan;

	SELECT IFNULL(m.persen, 0) INTO v_persen
	FROM penjualan p
	LEFT JOIN margin_penjualan m ON p.idmargin_penjualan = m.idmargin_penjualan
	WHERE p.idpenjualan = NEW.penjualan_idpenjualan;

	SET v_margin = ROUND(v_subtotal * (v_persen / 100));
	SET v_subtotal_margin = v_subtotal + v_margin;
	SET v_ppn = fn_hitung_ppn(v_subtotal_margin);
	SET v_total = v_subtotal_margin + v_ppn;

	UPDATE penjualan
	SET subtotal_nilai = v_subtotal,
	    ppn = v_ppn,
	    total_nilai = v_total
	WHERE idpenjualan = NEW.penjualan_idpenjualan;
END$$
DELIMITER ;

-- D. Trigger Kartu Stok Penjualan: Mutasi Keluar Kasir
DELIMITER $$
CREATE TRIGGER trg_kartu_stok_penjualan
AFTER INSERT ON detail_penjualan
FOR EACH ROW
BEGIN
	DECLARE stok_lama INT;
	DECLARE stok_baru INT;

	SET stok_lama = fn_cek_stok(NEW.idbarang);
	SET stok_baru = stok_lama - NEW.jumlah;

	INSERT INTO kartu_stok (jenis_transaksi, masuk, keluar, stock, created_at, idtransaksi, idbarang)
	VALUES ('K', 0, NEW.jumlah, stok_baru, NOW(), NEW.penjualan_idpenjualan, NEW.idbarang);
END$$
DELIMITER ;

-- E. Trigger Kartu Stok Retur: Mutasi Keluar Retur ke Vendor
DELIMITER $$
CREATE TRIGGER trg_kartu_stok_retur
AFTER INSERT ON detail_retur
FOR EACH ROW
BEGIN
	DECLARE id_brg INT;
	DECLARE stok_lama INT;
	DECLARE stok_baru INT;

	SELECT barang_idbarang INTO id_brg FROM detail_penerimaan WHERE iddetail_penerimaan = NEW.iddetail_penerimaan;
	SET stok_lama = fn_cek_stok(id_brg);
	SET stok_baru = stok_lama - NEW.jumlah;

	INSERT INTO kartu_stok (jenis_transaksi, masuk, keluar, stock, created_at, idtransaksi, idbarang)
	VALUES ('R', 0, NEW.jumlah, stok_baru, NOW(), NEW.idretur, id_brg);
END$$
DELIMITER ;

-- 6. Stored Procedure Pengadaan Status
DROP PROCEDURE IF EXISTS sp_pengadaan_status;
DELIMITER $$
CREATE PROCEDURE sp_pengadaan_status(p_status CHAR(1))
BEGIN
	SELECT
		p.idpengadaan,
		p.timestamp,
		p.status,
		p.subtotal_nilai,
		p.ppn,
		p.total_nilai,
		v.nama_vendor,
		u.username,
		d.iddetail_pengadaan,
		d.idbarang,
		d.jumlah,
		d.sisa,
		d.harga_satuan,
		b.nama AS nama_barang,
		s.nama_satuan
	FROM pengadaan p
	LEFT JOIN vendor v ON p.vendor_idvendor = v.idvendor
	LEFT JOIN user u ON p.user_iduser = u.iduser
	LEFT JOIN detail_pengadaan d ON p.idpengadaan = d.idpengadaan
	LEFT JOIN barang b ON d.idbarang = b.idbarang
	LEFT JOIN satuan s ON b.idsatuan = s.idsatuan
	WHERE p.status = p_status
	ORDER BY p.idpengadaan DESC;
END$$
DELIMITER ;
