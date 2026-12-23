-- Дедупликация загруженных файлов (P6, задача 6.3)
-- Хэш содержимого (SHA-256) позволяет отклонить повторную загрузку того же файла
-- тем же учеником. Для старых записей значение остаётся NULL.

ALTER TABLE uploads ADD COLUMN checksum CHAR(64) DEFAULT NULL;
ALTER TABLE uploads ADD INDEX idx_uploads_checksum (checksum);
