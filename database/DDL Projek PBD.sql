USE uts_pbd_026;

CREATE TABLE satuan (
    idsatuan INT AUTO_INCREMENT,
    nama_satuan VARCHAR(45),
    status TINYINT,
    PRIMARY KEY (idsatuan)
);

CREATE TABLE vendor (
    idvendor INT AUTO_INCREMENT,
    nama_vendor VARCHAR(100),
    badan_hukum CHAR(1),
    status CHAR(1),
    PRIMARY KEY (idvendor)
);

CREATE TABLE role (
    idrole INT AUTO_INCREMENT,
    nama_role VARCHAR(100),
    PRIMARY KEY (idrole)
);

CREATE TABLE user (
    iduser INT AUTO_INCREMENT,
    username VARCHAR(45),
    password VARCHAR(100),
    idrole INT,
    PRIMARY KEY (iduser),
    FOREIGN KEY (idrole) REFERENCES role (idrole)
);

CREATE TABLE barang (
    idbarang INT AUTO_INCREMENT,
    jenis CHAR(1),
    nama VARCHAR(45),
    idsatuan INT,
    status TINYINT,
    harga INT,
    PRIMARY KEY (idbarang),
    FOREIGN KEY (idsatuan) REFERENCES satuan (idsatuan)
);

CREATE TABLE kartu_stok (
    idkartu_stok INT AUTO_INCREMENT,
    jenis_transaksi CHAR(1),
    masuk INT DEFAULT 0,
    keluar INT DEFAULT 0,
    stock INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    idtransaksi INT,
    idbarang INT,
    PRIMARY KEY (idkartu_stok),
    FOREIGN KEY (idbarang) REFERENCES barang (idbarang)
);

CREATE TABLE margin_penjualan (
    idmargin_penjualan INT AUTO_INCREMENT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    persen DOUBLE,
    status TINYINT,
    iduser INT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (idmargin_penjualan),
    FOREIGN KEY (iduser) REFERENCES user (iduser)
);

CREATE TABLE pengadaan (
    idpengadaan BIGINT AUTO_INCREMENT,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    user_iduser INT,
    status CHAR(1) DEFAULT 'P',
    vendor_idvendor INT,
    subtotal_nilai INT DEFAULT 0,
    ppn INT DEFAULT 0,
    total_nilai INT DEFAULT 0,
    PRIMARY KEY (idpengadaan),
    FOREIGN KEY (user_iduser) REFERENCES user (iduser),
    FOREIGN KEY (vendor_idvendor) REFERENCES vendor (idvendor)
);

CREATE TABLE detail_pengadaan (
    iddetail_pengadaan BIGINT AUTO_INCREMENT,
    harga_satuan INT,
    jumlah INT,
    sub_total INT,
    sisa INT NOT NULL DEFAULT 0,
    idbarang INT,
    idpengadaan BIGINT,
    PRIMARY KEY (iddetail_pengadaan),
    FOREIGN KEY (idbarang) REFERENCES barang (idbarang),
    FOREIGN KEY (idpengadaan) REFERENCES pengadaan (idpengadaan)
);

CREATE TABLE penerimaan (
    idpenerimaan BIGINT AUTO_INCREMENT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status CHAR(1) DEFAULT 'A',
    idpengadaan BIGINT,
    iduser INT,
    PRIMARY KEY (idpenerimaan),
    FOREIGN KEY (idpengadaan) REFERENCES pengadaan (idpengadaan),
    FOREIGN KEY (iduser) REFERENCES user (iduser)
);

CREATE TABLE detail_penerimaan (
    iddetail_penerimaan BIGINT AUTO_INCREMENT,
    idpenerimaan BIGINT,
    barang_idbarang INT,
    jumlah_terima INT,
    harga_satuan_terima INT,
    sub_total_terima INT,
    PRIMARY KEY (iddetail_penerimaan),
    FOREIGN KEY (idpenerimaan) REFERENCES penerimaan (idpenerimaan),
    FOREIGN KEY (barang_idbarang) REFERENCES barang (idbarang)
);

CREATE TABLE retur (
    idretur BIGINT AUTO_INCREMENT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    idpenerimaan BIGINT,
    idpengadaan BIGINT,
    iduser INT,
    PRIMARY KEY (idretur),
    FOREIGN KEY (idpenerimaan) REFERENCES penerimaan (idpenerimaan),
    FOREIGN KEY (idpengadaan) REFERENCES pengadaan (idpengadaan),
    FOREIGN KEY (iduser) REFERENCES user (iduser)
);

CREATE TABLE detail_retur (
    iddetail_retur INT AUTO_INCREMENT,
    jumlah INT,
    alasan VARCHAR(200),
    idretur BIGINT,
    iddetail_penerimaan BIGINT,
    PRIMARY KEY (iddetail_retur),
    FOREIGN KEY (idretur) REFERENCES retur (idretur),
    FOREIGN KEY (iddetail_penerimaan) REFERENCES detail_penerimaan (iddetail_penerimaan)
);

CREATE TABLE penjualan (
    idpenjualan INT AUTO_INCREMENT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    subtotal_nilai INT DEFAULT 0,
    ppn INT DEFAULT 0,
    total_nilai INT DEFAULT 0,
    iduser INT,
    idmargin_penjualan INT,
    PRIMARY KEY (idpenjualan),
    FOREIGN KEY (iduser) REFERENCES user (iduser),
    FOREIGN KEY (idmargin_penjualan) REFERENCES margin_penjualan (idmargin_penjualan)
);

CREATE TABLE detail_penjualan (
    iddetail_penjualan BIGINT AUTO_INCREMENT,
    harga_satuan INT,
    jumlah INT,
    subtotal INT,
    penjualan_idpenjualan INT,
    idbarang INT,
    PRIMARY KEY (iddetail_penjualan),
    FOREIGN KEY (penjualan_idpenjualan) REFERENCES penjualan (idpenjualan),
    FOREIGN KEY (idbarang) REFERENCES barang (idbarang)
);
