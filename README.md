# Sistema de Registro de Llamados de Atención - SENA

Sistema web para el registro y gestión de llamados de atención a aprendices del SENA, conforme al Reglamento del Aprendiz (Acuerdo 009 de 2024), Capítulo V, Artículos 45º a 47º.

## Requisitos

- XAMPP (Apache + MySQL + PHP 7.4+)
- Composer
- Navegador web moderno

## Instalación

### 1. Copiar archivos

Copiar la carpeta `Reportes/` dentro de `C:\xampp\htdocs\`

### 2. Instalar dependencias

Abrir PowerShell o CMD en `C:\xampp\htdocs\Reportes\` y ejecutar:

```bash
composer install
```

### 3. Configurar base de datos

1. Iniciar Apache y MySQL desde el Panel de Control de XAMPP
2. Abrir phpMyAdmin: http://localhost/phpmyadmin
3. Ir a la pestaña "Importar"
4. Seleccionar el archivo `config/database.sql`
5. Hacer clic en "Continuar" / "Go"

### 4. Configurar correo (opcional)

Editar el archivo `config/db.php` y configurar las constantes SMTP:

```php
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'tu_correo@gmail.com');
define('SMTP_PASS', 'tu_contraseña_de_aplicación');
```

### 5. Acceder al sistema

Abrir el navegador en: http://localhost/Reportes/

### 6. Credenciales de acceso

| Rol | Email | Contraseña |
|-----|-------|------------|
| Administrador | admin@sena.edu.co | password123 |
| Instructor | carlos.mendoza@sena.edu.co | password123 |
| Coordinador | ana.rodriguez@sena.edu.co | password123 |

## Uso

### Importar aprendices

1. Crear un archivo CSV con los datos (ver `sample_learners.csv` como ejemplo)
2. Ir a **Aprendices > Importar CSV**
3. Subir el archivo y revisar la vista previa
4. Confirmar la importación

### Registrar un llamado de atención

1. Ir a **Llamados de Atención > Nuevo Llamado**
2. Buscar y seleccionar el aprendiz
3. Seleccionar tipo (académico/disciplinario) y etapa
4. Describir los hechos
5. Adjuntar evidencia (opcional)
6. Guardar

**Reglas automáticas:**
- Si es el 2º llamado, el sistema exige orientaciones/recomendaciones
- Si ya tiene 2 llamados, el sistema bloquea y sugiere crear Plan de Mejoramiento

### Crear Plan de Mejoramiento

1. Acceder desde un llamado bloqueado o desde la ficha del aprendiz
2. Detallar resultados/actividades/evidencias
3. Establecer fecha límite (máx. 20 días para académico)
4. Registrar firma del aprendiz

### Consultar reportes

- **Historial individual:** Línea de tiempo completa del aprendiz
- **Consolidado:** Tabla filtrable por programa, ficha, estado
- **Exportación:** PDF y CSV disponibles

## Estructura del Proyecto

```
Reportes/
├── config/           # Conexión BD + script SQL
├── includes/         # Funciones reutilizables
├── modules/          # Módulos funcionales
│   ├── auth/         # Login/Logout
│   ├── dashboard/    # Panel principal
│   ├── aprendices/   # Gestión de aprendices
│   ├── llamados/     # Registro de llamados
│   ├── planes_mejoramiento/ # Planes de mejoramiento
│   └── reportes/     # Consultas y exportación
├── assets/           # CSS y JavaScript
├── uploads/          # Evidencias y reportes
└── api/              # Endpoints AJAX
```

## Reglas de Negocio (Art. 46º)

- **Académicos:** Máx. 2 por etapa (lectiva/productiva)
- **Disciplinarios:** Máx. 2 en todo el programa
- **Planes académicos:** Máx. 20 días calendario
- **Planes disciplinarios:** Máx. 1 por etapa lectiva, 1 por productiva
- **Incumplimiento:** Remisión automática al Comité de Evaluación

## Notas Técnicas

- PHP nativo con PDO (sentencias preparadas)
- Bootstrap 5 para interfaz responsive
- PHPMailer para notificaciones por correo
- DOMPDF para exportación de reportes PDF
- Autenticación con sesiones PHP
- CSRF protection en todos los formularios
