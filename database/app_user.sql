-- PREVERIX PMV — Usuario MySQL exclusivo para la aplicación web (principio de mínimo privilegio, S4)
-- Ejecutar como administrador (root) en MySQL/MariaDB.
-- IMPORTANTE: Reemplazar 'REEMPLAZAR_POR_PASSWORD_SEGURA' por una contraseña segura y configurarla en `.env` (DB_USER / DB_PASS).

CREATE USER IF NOT EXISTS 'preverix_app'@'localhost' IDENTIFIED BY 'REEMPLAZAR_POR_PASSWORD_SEGURA';
CREATE USER IF NOT EXISTS 'preverix_app'@'127.0.0.1' IDENTIFIED BY 'REEMPLAZAR_POR_PASSWORD_SEGURA';

-- Permisos mínimos sobre la base `preverix` (nunca root ni permisos globales *.*)
GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON preverix.* TO 'preverix_app'@'127.0.0.1';

-- Permiso acotado exclusivamente sobre `accion` para regenerar pasos en estado Pendiente del Plan R01 (app/agente.php)
GRANT DELETE ON preverix.accion TO 'preverix_app'@'localhost';
GRANT DELETE ON preverix.accion TO 'preverix_app'@'127.0.0.1';

FLUSH PRIVILEGES;

-- Verificación de privilegios asignados
SHOW GRANTS FOR 'preverix_app'@'localhost';
SHOW GRANTS FOR 'preverix_app'@'127.0.0.1';
