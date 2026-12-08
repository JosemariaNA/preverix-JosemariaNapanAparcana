-- ============================================================================
-- PREVERIX PMV — Usuario MySQL de solo lectura para el Servidor MCP Python
-- Regla R-12.1 / INV-7: El servidor MCP nunca usa `root` y solo tiene `SELECT`.
-- ============================================================================

CREATE USER IF NOT EXISTS 'preverix_mcp_ro'@'localhost'
    IDENTIFIED BY 'Cambiar_Password_MCP_2026!';

CREATE USER IF NOT EXISTS 'preverix_mcp_ro'@'127.0.0.1'
    IDENTIFIED BY 'Cambiar_Password_MCP_2026!';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'preverix_mcp_ro'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'preverix_mcp_ro'@'127.0.0.1';

GRANT SELECT ON preverix.* TO 'preverix_mcp_ro'@'localhost';
GRANT SELECT ON preverix.* TO 'preverix_mcp_ro'@'127.0.0.1';

FLUSH PRIVILEGES;

-- Verificación de privilegios (debe mostrar únicamente USAGE y SELECT):
SHOW GRANTS FOR 'preverix_mcp_ro'@'localhost';
