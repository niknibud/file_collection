-- Оптимизация индексов (P2, задача 2.3)
-- UNIQUE по username уже создаёт индекс, отдельный idx_username избыточен.
-- role имеет только 2 значения: индекс низкой селективности, не используется в запросах.
-- Составной индекс покрывает getUserFiles(): WHERE user_id = ? ORDER BY created_at DESC.

ALTER TABLE users DROP INDEX idx_username;
ALTER TABLE users DROP INDEX idx_role;
ALTER TABLE uploads ADD INDEX idx_user_created (user_id, created_at DESC);
