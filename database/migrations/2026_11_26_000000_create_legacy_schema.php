<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlsrv') {
            throw new RuntimeException('El esquema inicial requiere SQL Server.');
        }

        DB::transaction(function (): void {
            $database = DB::selectOne("
                SELECT CONVERT(varchar(128), DATABASEPROPERTYEX(DB_NAME(), 'Collation')) AS collation,
                       HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'VIEW DEFINITION') AS can_view
            ");
            if (! $database->can_view || $database->collation !== 'Modern_Spanish_CI_AS') {
                throw new RuntimeException('Se requiere VIEW DEFINITION y collation Modern_Spanish_CI_AS.');
            }

            $objects = DB::select("
                SELECT SCHEMA_NAME(schema_id) AS schema_name, name
                FROM sys.objects
                WHERE is_ms_shipped = 0 AND type IN ('U', 'V', 'P', 'FN', 'IF', 'TF', 'SN')
                  AND NOT (schema_id = SCHEMA_ID('dbo') AND name = 'migrations' AND type = 'U')
            ");
            if ($objects !== []) {
                throw new RuntimeException('La migración inicial solo admite una base vacía.');
            }

            DB::unprepared(<<<'SQL'
                CREATE TABLE dbo.Aplicativo (
                    Id int IDENTITY(1,1) NOT NULL,
                    AplicativoId varchar(15) NOT NULL,
                    Nombre varchar(100) NULL,
                    Estado char(1) NULL,
                    CONSTRAINT PK_Aplicativo PRIMARY KEY CLUSTERED (AplicativoId)
                );
                CREATE TABLE dbo.Cliente (
                    ClienteId int IDENTITY(1,1) NOT NULL,
                    Nit varchar(15) NULL,
                    Nombre varchar(100) NULL,
                    Estado char(1) NULL,
                    Imagen varchar(190) NULL,
                    CONSTRAINT PK_Cliente PRIMARY KEY CLUSTERED (ClienteId)
                );
                CREATE UNIQUE INDEX IX_Cliente_Nit ON dbo.Cliente (Nit);
                CREATE TABLE dbo.AplicativoCliente (
                    AplicativoClienteId int IDENTITY(1,1) NOT NULL,
                    ClienteId int NOT NULL,
                    AplicativoId varchar(15) NOT NULL,
                    Proveedor varchar(80) NULL,
                    Usuario varchar(50) NULL,
                    Clave varchar(50) NULL,
                    BaseDatos varchar(80) NULL,
                    DriverDB varchar(30) NULL,
                    Estado char(1) NULL,
                    FechaRegistro datetime NULL,
                    HostDB varchar(30) NULL,
                    NumUsuLic int NULL,
                    ClaveAPI varchar(200) NULL,
                    IcodeWubook int NULL,
                    CONSTRAINT PK_AplicativoCliente PRIMARY KEY CLUSTERED (AplicativoClienteId),
                    CONSTRAINT FK_AplicativoCliente_ClienteId FOREIGN KEY (ClienteId) REFERENCES dbo.Cliente (ClienteId),
                    CONSTRAINT FK_AplicativoCliente_AplicativoId FOREIGN KEY (AplicativoId) REFERENCES dbo.Aplicativo (AplicativoId)
                );
                CREATE UNIQUE INDEX IX_AplicativoCliente_Cliente_Aplicativo ON dbo.AplicativoCliente (ClienteId, AplicativoId);
                CREATE TABLE dbo.Modulo (
                    Id int IDENTITY(1,1) NOT NULL,
                    ModuloId varchar(15) NOT NULL,
                    AplicativoId varchar(15) NOT NULL,
                    Nombre varchar(100) NULL,
                    Estado char(1) NULL,
                    CONSTRAINT PK_Modulo PRIMARY KEY CLUSTERED (ModuloId),
                    CONSTRAINT FK_Modulo_AplicativoId FOREIGN KEY (AplicativoId) REFERENCES dbo.Aplicativo (AplicativoId)
                );
                CREATE TABLE dbo.ModuloAcceso (
                    ModuloAccesoId int IDENTITY(1,1) NOT NULL,
                    AplicativoClienteId int NOT NULL,
                    ModuloId varchar(15) NOT NULL,
                    CONSTRAINT PK_ModuloAcceso PRIMARY KEY CLUSTERED (ModuloAccesoId),
                    CONSTRAINT FK_ModuloAcceso_AplicativoClienteId FOREIGN KEY (AplicativoClienteId) REFERENCES dbo.AplicativoCliente (AplicativoClienteId),
                    CONSTRAINT FK_ModuloAcceso_ModuloId FOREIGN KEY (ModuloId) REFERENCES dbo.Modulo (ModuloId)
                );
                CREATE UNIQUE INDEX IX_ModuloAcceso_AplicativoCliente_Modulo ON dbo.ModuloAcceso (AplicativoClienteId, ModuloId);
                CREATE TABLE dbo.Ingreso (
                    IngresoId int IDENTITY(1,1) NOT NULL,
                    ClienteId int NOT NULL,
                    AplicativoId varchar(15) NOT NULL,
                    IpLocal varchar(20) NULL,
                    IpServidor varchar(20) NULL,
                    FechaIni datetime NULL,
                    FechaFin datetime NULL,
                    Estado char(1) NULL,
                    intUsuarioId int NULL,
                    strUsuarioId varchar(60) NULL,
                    CONSTRAINT PK_Ingreso PRIMARY KEY CLUSTERED (IngresoId),
                    CONSTRAINT FK_Ingreso_ClienteId FOREIGN KEY (ClienteId) REFERENCES dbo.Cliente (ClienteId),
                    CONSTRAINT FK_Ingreso_AplicativoId FOREIGN KEY (AplicativoId) REFERENCES dbo.Aplicativo (AplicativoId)
                );
                CREATE INDEX IX_Ingreso_Principal ON dbo.Ingreso (ClienteId, AplicativoId, strUsuarioId, Estado);
                CREATE TABLE dbo.Usuario (
                    UsuarioId int IDENTITY(1,1) NOT NULL,
                    CodigoUsuario varchar(15) NOT NULL,
                    Cedula varchar(15) NOT NULL,
                    AplicativoClienteId int NULL,
                    Nombre varchar(50) NULL,
                    CONSTRAINT PK_UsuarioId PRIMARY KEY CLUSTERED (UsuarioId)
                );
            SQL);

        });
    }

    public function down(): void
    {
        throw new RuntimeException('La migración inicial no se revierte automáticamente para proteger los datos.');
    }
};
