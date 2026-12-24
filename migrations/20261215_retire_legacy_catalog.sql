-- OPSIONAL — untuk database yang sudah berisi katalog lama (kopi/makanan). TIDAK menghapus data:
-- hanya menonaktifkan produk & kategori lama agar riwayat pesanan lama tetap utuh. BACKUP DATABASE TERLEBIH DAHULU.
UPDATE products SET is_active = 0, tersedia = 0 WHERE brand_id IS NULL AND (catatan_internal IS NULL OR catatan_internal = '')
  AND category_id IN (SELECT id FROM categories WHERE nama IN ('Coffe','Non-Coffe','Desert','Food'));
UPDATE categories SET is_active = 0 WHERE nama IN ('Coffe','Non-Coffe','Desert','Food');
