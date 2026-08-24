-- =====================================================
-- BASE DE DATOS: Registro de Llamados de Atención SENA
-- Reglamento del Aprendiz - Acuerdo 009 de 2024
-- =====================================================

CREATE DATABASE IF NOT EXISTS sena_llamados CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sena_llamados;

-- =====================================================
-- TABLAS DE ESTRUCTURA INSTITUCIONAL
-- =====================================================

CREATE TABLE centros_formacion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    direccion VARCHAR(200),
    telefono VARCHAR(20),
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE programas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(200) NOT NULL,
    nivel ENUM('tecnico','tecnologo','complementaria') DEFAULT 'tecnico',
    id_centro INT NOT NULL,
    duracion_horas INT DEFAULT 0,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_centro) REFERENCES centros_formacion(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE fichas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero_ficha VARCHAR(20) NOT NULL UNIQUE,
    id_programa INT NOT NULL,
    jornada ENUM('manana','tarde','nocturna','mixta') DEFAULT 'manana',
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    etapa_lectiva_inicio DATE NULL,
    etapa_lectiva_fin DATE NULL,
    etapa_productiva_inicio DATE NULL,
    etapa_productiva_fin DATE NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_programa) REFERENCES programas(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- TABLA DE USUARIOS Y ROLES
-- =====================================================

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    apellido VARCHAR(100),
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin','instructor','coordinador') DEFAULT 'instructor',
    id_centro INT,
    activo TINYINT(1) DEFAULT 1,
    ultimo_acceso DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (id_centro) REFERENCES centros_formacion(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Asignación Instructor ↔ Fichas (N:N)
CREATE TABLE instructor_fichas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_ficha INT NOT NULL,
    UNIQUE KEY unique_asignacion (id_usuario, id_ficha),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (id_ficha) REFERENCES fichas(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================
-- TABLA DE APRENDICES
-- =====================================================

CREATE TABLE aprendices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo_doc ENUM('cc','ti','ce','pa','rc','ms') DEFAULT 'cc',
    numero_doc VARCHAR(20) NOT NULL,
    nombres VARCHAR(100) NOT NULL,
    apellidos VARCHAR(100) NOT NULL,
    email VARCHAR(150),
    celular VARCHAR(20),
    direccion VARCHAR(200),
    fecha_nacimiento DATE,
    id_ficha INT NOT NULL,
    estadoactivo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_documento (tipo_doc, numero_doc),
    INDEX idx_ficha (id_ficha),
    INDEX idx_nombre (nombres, apellidos),
    FOREIGN KEY (id_ficha) REFERENCES fichas(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- LLAMADOS DE ATENCIÓN (Art. 45º-47º)
-- =====================================================

CREATE TABLE llamados_atencion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_aprendiz INT NOT NULL,
    id_instructor INT NOT NULL,
    tipo ENUM('academico','disciplinario') NOT NULL,
    etapa ENUM('lectiva','productiva') NOT NULL,
    numero_llamado TINYINT NOT NULL COMMENT '1 o 2 segun el tipo',
    descripcion_hechos TEXT NOT NULL,
    orientaciones TEXT NULL COMMENT 'Obligatorio en 2do llamado academico',
    recomendaciones TEXT NULL COMMENT 'Obligatorio en 2do llamado disciplinario',
    evidencia_archivo VARCHAR(255) NULL,
    evidencia_nombre_original VARCHAR(255) NULL,
    fecha_hechos DATE NULL,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_aprendiz (id_aprendiz),
    INDEX idx_tipo_etapa (tipo, etapa),
    INDEX idx_fecha (fecha_registro),
    FOREIGN KEY (id_aprendiz) REFERENCES aprendices(id) ON DELETE RESTRICT,
    FOREIGN KEY (id_instructor) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- PLANES DE MEJORAMIENTO (Art. 46º)
-- =====================================================

CREATE TABLE planes_mejoramiento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_aprendiz INT NOT NULL,
    id_instructor_creador INT NOT NULL,
    tipo ENUM('academico','disciplinario') NOT NULL,
    etapa ENUM('lectiva','productiva') NOT NULL,
    numero_plan TINYINT NOT NULL DEFAULT 1 COMMENT '1 o 2 segun tipo',
    resultados_aprendizaje TEXT NOT NULL COMMENT 'RA no superados o comportamientos a mejorar',
    actividades TEXT NOT NULL,
    evidencias_requeridas TEXT NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_limite DATE NOT NULL,
    estado ENUM('en_curso','superado','no_superado') DEFAULT 'en_curso',
    observaciones_seguimiento TEXT NULL,
    firma_aprendiz TINYINT(1) DEFAULT 0,
    fecha_firma_aprendiz DATETIME NULL,
    firma_coordinador TINYINT(1) DEFAULT 0,
    fecha_firma_coordinador DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_aprendiz (id_aprendiz),
    INDEX idx_tipo_estado (tipo, estado),
    INDEX idx_fecha_limite (fecha_limite),
    FOREIGN KEY (id_aprendiz) REFERENCES aprendices(id) ON DELETE RESTRICT,
    FOREIGN KEY (id_instructor_creador) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- CASOS PARA COMITÉ DE EVALUACIÓN (Art. 48º-51º)
-- =====================================================

CREATE TABLE casos_comite (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_aprendiz INT NOT NULL,
    id_plan_mejoramiento INT NULL,
    id_llamado INT NULL,
    motivo TEXT NOT NULL,
    tipo_caso ENUM('condicionamiento','cancelacion','revision','otro') NOT NULL DEFAULT 'revision',
    fecha_remision TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('pendiente','en_revision','resuelto') DEFAULT 'pendiente',
    decision_comite TEXT NULL,
    fecha_resolucion DATETIME NULL,
    id_usuario_registro INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_aprendiz (id_aprendiz),
    INDEX idx_estado (estado),
    FOREIGN KEY (id_aprendiz) REFERENCES aprendices(id) ON DELETE RESTRICT,
    FOREIGN KEY (id_plan_mejoramiento) REFERENCES planes_mejoramiento(id) ON DELETE SET NULL,
    FOREIGN KEY (id_llamado) REFERENCES llamados_atencion(id) ON DELETE SET NULL,
    FOREIGN KEY (id_usuario_registro) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- AUDITORÍA (solo acciones críticas)
-- =====================================================

CREATE TABLE auditoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    accion VARCHAR(50) NOT NULL COMMENT 'login, logout, crear_llamado, crear_plan, cambiar_estado, eliminar',
    tabla_afectada VARCHAR(50) NULL,
    registro_id INT NULL,
    ip_address VARCHAR(45) NULL,
    detalles TEXT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuario (id_usuario),
    INDEX idx_fecha (fecha),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================
-- DATOS INICIALES
-- =====================================================

-- Centro de formación de ejemplo
INSERT INTO centros_formacion (nombre, direccion, telefono) VALUES
('Centro de Tecnologías y Teleinformática', 'Calle 52 # 63-12, Medellín', '(604) 5551234');

-- Programa de ejemplo
INSERT INTO programas (nombre, nivel, id_centro, duracion_horas) VALUES
('Tecnología en Desarrollo de Software por Componentes', 'tecnologo', 1, 2160);

-- Ficha de ejemplo
INSERT INTO fichas (numero_ficha, id_programa, jornada, fecha_inicio, fecha_fin, etapa_lectiva_inicio, etapa_lectiva_fin, etapa_productiva_inicio, etapa_productiva_fin) VALUES
('2456789', 1, 'manana', '2025-01-15', '2026-07-15', '2025-01-15', '2025-12-15', '2026-01-10', '2026-07-15');

-- Usuario Admin (password: admin123)
INSERT INTO usuarios (nombre, apellido, email, password_hash, rol, id_centro) VALUES
('Administrador', 'General', 'admin@sena.edu.co', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 1);

-- Usuario Instructor de ejemplo
INSERT INTO usuarios (nombre, apellido, email, password_hash, rol, id_centro) VALUES
('Carlos', 'Mendoza', 'carlos.mendoza@sena.edu.co', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'instructor', 1);

-- Usuario Coordinador de ejemplo
INSERT INTO usuarios (nombre, apellido, email, password_hash, rol, id_centro) VALUES
('Ana', 'Rodriguez', 'ana.rodriguez@sena.edu.co', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'coordinador', 1);

-- Asignar instructor a la ficha
INSERT INTO instructor_fichas (id_usuario, id_ficha) VALUES (2, 1);
