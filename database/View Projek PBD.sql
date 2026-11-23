USE uts_pbd_026;

-- 1. Simple View Master Data
CREATE OR REPLACE VIEW v_satuan AS
SELECT idsatuan AS id, nama_satuan AS nama, status
FROM satuan;

CREATE OR REPLACE VIEW v_vendor AS
SELECT idvendor AS id, nama_vendor AS nama, badan_hukum, status
FROM vendor;

CREATE OR REPLACE VIEW v_role AS
SELECT idrole AS id, nama_role AS nama
FROM role;

CREATE OR REPLACE VIEW v_user AS
SELECT iduser AS id, username AS 'nama user', password, idrole AS 'id role'
FROM user;

CREATE OR REPLACE VIEW v_barang AS
SELECT idbarang AS id, jenis, nama, idsatuan AS 'id satuan', status, harga
FROM barang;

CREATE OR REPLACE VIEW v_margin_penjualan AS
SELECT idmargin_penjualan AS id, created_at AS 'Dibuat pada', persen, status, iduser AS 'id user', updated_at AS 'Diperbarui pada'
FROM margin_penjualan;

-- 2. Simple View Stok & Transaksi
CREATE OR REPLACE VIEW v_kartu_stok AS
SELECT idkartu_stok AS id, jenis_transaksi AS 'jenis transaksi', masuk, keluar, stock AS stok, created_at AS 'tanggal transaksi', idtransaksi AS 'id transaksi', idbarang AS 'id barang'
FROM kartu_stok;

CREATE OR REPLACE VIEW v_pengadaan AS
SELECT idpengadaan AS id, timestamp AS 'tanggal pengadaan', user_iduser AS 'id user', status, vendor_idvendor AS 'id vendor', subtotal_nilai AS 'subtotal nilai', ppn, total_nilai AS 'total nilai'
FROM pengadaan;

CREATE OR REPLACE VIEW v_detail_pengadaan AS
SELECT iddetail_pengadaan AS id, harga_satuan AS 'harga satuan', jumlah, sub_total AS 'sub total', sisa, idbarang AS 'id barang', idpengadaan AS 'id pengadaan'
FROM detail_pengadaan;

CREATE OR REPLACE VIEW v_penerimaan AS
SELECT idpenerimaan AS id, created_at AS 'tanggal penerimaan', status, idpengadaan AS 'id pengadaan', iduser AS 'id user'
FROM penerimaan;

CREATE OR REPLACE VIEW v_detail_penerimaan AS
SELECT iddetail_penerimaan AS id, idpenerimaan AS 'id penerimaan', barang_idbarang AS 'id barang', jumlah_terima AS 'jumlah terima', harga_satuan_terima AS 'harga satuan terima', sub_total_terima AS 'sub total terima'
FROM detail_penerimaan;

CREATE OR REPLACE VIEW v_retur AS
SELECT idretur AS id, created_at AS 'tanggal retur', idpenerimaan AS 'id penerimaan', idpengadaan AS 'id pengadaan', iduser AS 'id user'
FROM retur;

CREATE OR REPLACE VIEW v_detail_retur AS
SELECT iddetail_retur AS id, jumlah, alasan, idretur AS 'id retur', iddetail_penerimaan AS 'id detail penerimaan'
FROM detail_retur;

CREATE OR REPLACE VIEW v_penjualan AS
SELECT idpenjualan AS id, created_at AS 'tanggal penjualan', subtotal_nilai AS 'subtotal nilai', ppn, total_nilai AS 'total nilai', iduser AS 'id user', idmargin_penjualan AS 'id margin penjualan'
FROM penjualan;

CREATE OR REPLACE VIEW v_detail_penjualan AS
SELECT iddetail_penjualan AS id, harga_satuan AS 'harga satuan', jumlah, subtotal, penjualan_idpenjualan AS 'id penjualan', idbarang AS 'id barang'
FROM detail_penjualan;