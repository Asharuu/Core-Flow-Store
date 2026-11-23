USE uts_pbd_026;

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

-- ----------------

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

-- ---------------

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

-- ---------------------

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

-- --------------------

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
