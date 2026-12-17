# OVERVIEW · Core (Version 1)

Sistema web para la **gestión integral de proyectos de construcción eléctrica**. Reúne en una sola plataforma el flujo de trabajo de cada proyecto, su presupuesto, los materiales que consume y los reportes para la toma de decisiones.

Este repositorio contiene el **producto base (core)**, desarrollado en **CodeIgniter 3**, que trabaja en conjunto con **Version 2**, desarrollada en **Laravel 11**.

---

## Contenido

- [Funcionalidades](#funcionalidades)
- [Arquitectura e integración](#arquitectura-e-integración)
- [Requisitos del servidor](#requisitos-del-servidor)

---

## Funcionalidades

| Área | Qué permite |
|---|---|
| **Proyectos** | Administrar los proyectos de construcción eléctrica y su operación diaria. |
| **Flujo de trabajo** | Dar seguimiento al *workflow*, sincronizado con Version 2. |
| **Presupuestos** | Controlar el presupuesto de los proyectos. |
| **Materiales e inventarios** | Registrar movimientos de materiales y dar seguimiento a las existencias. |
| **Conciliaciones** | Gestionar las conciliaciones de los proyectos. |
| **Reportes** | Generar reportes ejecutivos y exportarlos a Excel con PhpSpreadsheet. |

---

## Arquitectura e integración

El sistema se compone de dos aplicaciones que comparten la base de datos:

```mermaid
flowchart LR
    U([Usuarios]) --> V1["Version 1<br/>CodeIgniter 3<br/>(este repositorio)"]
    V1 <-->|"APIs internas y<br/>sincronización de workflow"| V2["Version 2<br/>Laravel 11"]
    V1 --> DB[("MySQL / MariaDB<br/>compartida")]
    V2 --> DB
```

### Responsabilidades

**Version 1 (CodeIgniter 3)** es la aplicación principal:

- Operación diaria.
- Gestión de proyectos.
- Movimientos de materiales.
- Exportación de reportes en Excel.

**Version 2 (Laravel 11)** es el servicio complementario:

- Expone APIs internas, por ejemplo `/api/v1/settings`.
- Administra la identidad visual con *Spatie Laravel Settings*.
- Controla los *feature flags* por cliente (`config/features.php` + `.env`).
- Sincroniza el *workflow* (`WorkflowSyncNotifier`).

---

## Requisitos del servidor

| Componente | Requisito |
|---|---|
| **PHP** | 8.2 recomendado |
| **Servidor web** | Apache 2.4+ con `mod_rewrite` y PHP-FPM (o equivalente) |
| **Base de datos** | MySQL o MariaDB (compartida con Version 2) |
| **Extensiones PHP** | `mbstring`, `gd`, `zip`, `xml`, `curl`, `intl`, `mysqli` / `pdo_mysql` |
| **Dependencias** | Composer: `phpoffice/phpspreadsheet`, `guzzlehttp/guzzle` y las demás definidas en `composer.json` |

> **PHP 8.2 o superior:** es necesario suprimir las advertencias `E_DEPRECATED` originadas por propiedades dinámicas, o declarar esas propiedades explícitamente.

---
