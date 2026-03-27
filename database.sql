-- =========================================================
-- Sistema de Gestion de Tareas Empresarial
-- Motor: MySQL 8.x / MariaDB compatible
-- =========================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

DROP DATABASE IF EXISTS sistema_tareas;
CREATE DATABASE sistema_tareas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sistema_tareas;

-- =========================================================
-- Tabla: usuarios
-- =========================================================
CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'empleado') NOT NULL,
    filial ENUM('comercial', 'logistica') NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuarios_rol (rol),
    INDEX idx_usuarios_filial (filial),
    INDEX idx_usuarios_activo (activo)
) ENGINE=InnoDB;

-- =========================================================
-- Tabla: tareas
-- =========================================================
CREATE TABLE tareas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(255) NOT NULL,
    descripcion TEXT NULL,
    filial ENUM('comercial', 'logistica') NOT NULL,
    responsable_id INT UNSIGNED NOT NULL,
    prioridad ENUM('alta', 'media', 'baja') NOT NULL DEFAULT 'media',
    estado ENUM('pendiente', 'en_progreso', 'completada', 'vencida') NOT NULL DEFAULT 'pendiente',
    fecha_inicio DATE NULL,
    dias_estimados INT UNSIGNED NULL,
    fecha_limite DATE NOT NULL,
    fecha_completado DATETIME NULL,
    es_recurrente TINYINT(1) NOT NULL DEFAULT 0,
    frecuencia_recurrencia ENUM('diaria', 'semanal', 'mensual') NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    creado_por INT UNSIGNED NOT NULL,
    CONSTRAINT fk_tareas_responsable
        FOREIGN KEY (responsable_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_tareas_creado_por
        FOREIGN KEY (creado_por) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_tareas_estado (estado),
    INDEX idx_tareas_prioridad (prioridad),
    INDEX idx_tareas_filial (filial),
    INDEX idx_tareas_responsable (responsable_id),
    INDEX idx_tareas_fecha_limite (fecha_limite),
    INDEX idx_tareas_recurrente (es_recurrente, frecuencia_recurrencia)
) ENGINE=InnoDB;

-- =========================================================
-- Migracion para bases existentes
-- Ejecutar una sola vez si la tabla ya existia sin fecha_completado
-- =========================================================
ALTER TABLE tareas ADD COLUMN IF NOT EXISTS fecha_completado DATETIME NULL;
ALTER TABLE tareas ADD COLUMN IF NOT EXISTS fecha_inicio DATE NULL;
ALTER TABLE tareas ADD COLUMN IF NOT EXISTS dias_estimados INT UNSIGNED NULL;

-- =========================================================
-- Tabla: recurrente_checks (seguimiento diario/semanal)
-- =========================================================
CREATE TABLE IF NOT EXISTS recurrente_checks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tarea_id INT UNSIGNED NOT NULL,
    fecha_objetivo DATE NOT NULL,
    fecha_check DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    usuario_id INT UNSIGNED NOT NULL,
    comentario VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_recurrente_checks_tarea
        FOREIGN KEY (tarea_id) REFERENCES tareas(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_recurrente_checks_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    UNIQUE KEY uq_recurrente_tarea_fecha (tarea_id, fecha_objetivo),
    INDEX idx_recurrente_checks_fecha (fecha_objetivo),
    INDEX idx_recurrente_checks_usuario (usuario_id),
    INDEX idx_recurrente_checks_tarea (tarea_id)
) ENGINE=InnoDB;

-- =========================================================
-- Tabla: comentarios
-- =========================================================
CREATE TABLE comentarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tarea_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    contenido TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comentarios_tarea
        FOREIGN KEY (tarea_id) REFERENCES tareas(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_comentarios_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_comentarios_tarea (tarea_id),
    INDEX idx_comentarios_usuario (usuario_id),
    INDEX idx_comentarios_created_at (created_at)
) ENGINE=InnoDB;

-- =========================================================
-- Tabla: archivos
-- =========================================================
CREATE TABLE archivos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tarea_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    ruta VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_archivos_tarea
        FOREIGN KEY (tarea_id) REFERENCES tareas(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_archivos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_archivos_tarea (tarea_id),
    INDEX idx_archivos_usuario (usuario_id),
    INDEX idx_archivos_created_at (created_at)
) ENGINE=InnoDB;

-- =========================================================
-- Datos de ejemplo
-- Nota: hash corresponde a la password "password"
-- =========================================================
INSERT INTO usuarios (nombre, email, password_hash, rol, filial, activo) VALUES
('Admin Comercial', 'admin.comercial@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'comercial', 1),
('Admin Logistica', 'admin.logistica@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'logistica', 1),
('Ana Ventas', 'ana.ventas@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'empleado', 'comercial', 1),
('Luis Ventas', 'luis.ventas@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'empleado', 'comercial', 1),
('Carla Marketing', 'carla.marketing@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'empleado', 'comercial', 1),
('Pedro Almacen', 'pedro.almacen@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'empleado', 'logistica', 1),
('Sofia Transporte', 'sofia.transporte@empresa.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'empleado', 'logistica', 1);

-- IDs esperados de usuarios:
-- 1 Admin Comercial, 2 Admin Logistica, 3 Ana, 4 Luis, 5 Carla, 6 Pedro, 7 Sofia

INSERT INTO tareas (
    titulo, descripcion, filial, responsable_id, prioridad, estado,
    fecha_limite, es_recurrente, frecuencia_recurrencia, creado_por
) VALUES
('Revision diaria de leads', 'Validar y clasificar nuevos leads del CRM.', 'comercial', 3, 'alta', 'pendiente', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1, 'diaria', 1),
('Seguimiento a clientes clave', 'Contactar clientes premium y registrar novedades.', 'comercial', 4, 'media', 'en_progreso', DATE_ADD(CURDATE(), INTERVAL 2 DAY), 1, 'semanal', 1),
('Actualizacion de precios', 'Revisar lista de precios de productos estrategicos.', 'comercial', 5, 'alta', 'completada', CURDATE(), 0, NULL, 1),
('Reporte comercial semanal', 'Preparar reporte consolidado para direccion.', 'comercial', 3, 'media', 'vencida', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 1, 'semanal', 1),
('Plan de promociones mensual', 'Definir promociones para el siguiente mes.', 'comercial', 5, 'baja', 'pendiente', DATE_ADD(CURDATE(), INTERVAL 7 DAY), 1, 'mensual', 1),
('Control diario de inventario', 'Verificar diferencias de stock por bodega.', 'logistica', 6, 'alta', 'pendiente', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1, 'diaria', 2),
('Coordinacion de rutas', 'Actualizar rutas de reparto y tiempos estimados.', 'logistica', 7, 'media', 'en_progreso', DATE_ADD(CURDATE(), INTERVAL 3 DAY), 1, 'diaria', 2),
('Mantenimiento preventivo montacargas', 'Registrar checklist y observaciones tecnicas.', 'logistica', 6, 'media', 'completada', CURDATE(), 1, 'mensual', 2),
('Auditoria de despacho', 'Revisar despacho pendiente de la semana anterior.', 'logistica', 7, 'alta', 'vencida', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 0, NULL, 2),
('Capacitacion seguridad operativa', 'Sesion interna de protocolos de seguridad.', 'logistica', 6, 'baja', 'pendiente', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 0, NULL, 2);

INSERT INTO comentarios (tarea_id, usuario_id, contenido) VALUES
(1, 3, 'Se revisaron 18 leads y se priorizaron 5 oportunidades.'),
(2, 4, 'Cliente principal solicito propuesta actualizada para cierre trimestral.'),
(4, 1, 'Revisar causa de retraso para evitar recurrencia.'),
(6, 6, 'Inventario validado en bodega central, sin diferencias criticas.'),
(9, 7, 'Pendiente aprobacion del jefe de turno para cerrar auditoria.');

INSERT INTO archivos (tarea_id, usuario_id, nombre_archivo, ruta) VALUES
(2, 4, 'seguimiento_clientes.xlsx', 'uploads/65f1a4c2a3d11_seguimiento_clientes.xlsx'),
(3, 5, 'lista_precios_marzo.pdf', 'uploads/65f1a4d3b4e22_lista_precios_marzo.pdf'),
(6, 6, 'inventario_bodega.jpg', 'uploads/65f1a4e4c5f33_inventario_bodega.jpg'),
(8, 6, 'checklist_montacargas.pdf', 'uploads/65f1a4f5d6044_checklist_montacargas.pdf');

-- =========================================================
-- Consultas utiles de validacion (opcional)
-- =========================================================
-- SELECT COUNT(*) AS total_usuarios FROM usuarios;
-- SELECT COUNT(*) AS total_tareas FROM tareas;
-- SELECT estado, COUNT(*) FROM tareas GROUP BY estado;
