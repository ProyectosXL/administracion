<?php

class Sucursal
{
    private $cid;
    public $cid_central; // Público para acceso desde controladores
    private $cid_locales;
    private $conexion; 
    public $cid_uy; // Público para acceso desde controladores
    
    function __construct()
    {
        require_once __DIR__.'/../../class/conexion.php';
        $this->cid = new Conexion();

        $this->cid_central = $this->cid->conectar('central');
        $this->cid_locales =($this->cid->env == 'DEV') ? $this->cid->conectar('central') : $this->cid->conectar('locales');
        $this->cid_uy = $this->cid->conectar('uy');

        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }

        if(isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'uy'){
            $this->cid_locales =  $this->cid->conectar('suc_uy');
        }

        if(isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy'){
            $this->conexion = $this->cid->conectar('suc_uy');
        }else{
            $this->conexion = $this->cid->conectar('central');
        }
    } 

    public function traerTodosLosMediosDePago()
    {
        try {
            if(isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'uy') {
                $sql = "SELECT DISTINCT(MEDIO_PAGO) MEDIO_PAGO 
                        FROM RO_T_VENTA_DIARIA_SUCURSALES_UY
                        ORDER BY MEDIO_PAGO";
                $cid = $this->cid_locales;
            } else {
                $sql = "SELECT DISTINCT(MEDIO_PAGO) MEDIO_PAGO 
                        FROM ".$this->cid->prefix."RO_T_VENTA_DIARIA_SUCURSALES 
                        WHERE MEDIO_PAGO IS NOT NULL
                        ORDER BY MEDIO_PAGO";
                $cid = $this->cid_locales;
            }
            
            $stmt = sqlsrv_query($cid, $sql);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                throw new Exception("Error en la consulta SQL: " . print_r($errors, true));
            }

            $rows = array();
            while ($v = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $rows[] = $v;
            }

            return $rows;
            
        } catch (Exception $e) {
            error_log($e->getMessage());
            throw $e;
        }
    }

    public function traerImportesTotalesPorPeriodo ($nroSucursal, $desde, $hasta, $medioDePago  )
    {
        $tabla = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'uy') ? "RO_T_VENTA_DIARIA_SUCURSALES_UY" : "RO_T_VENTA_DIARIA_SUCURSALES";

        $sql = "SELECT * FROM  ".$this->cid->prefix.$tabla." where nro_sucursal = '$nroSucursal' 
        AND FECHA BETWEEN '$desde' AND '$hasta' 
        AND MEDIO_PAGO = '$medioDePago' 
        ORDER BY FECHA";
        
        $stmt = sqlsrv_query($this->cid_locales, $sql);

        try{
            $rows = array();
            while ($v = sqlsrv_fetch_array($stmt)) {
                $rows[] = $v;
            }
            return $rows;
        } catch (\Throwable $th){
            print_r($th);
        }
    }

    public function traerLocales($orderByName = null)
    {
        if((isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') || (isset($_SESSION['entorno']) &&  $_SESSION['entorno'] == 'uy')){
            $sql = "SELECT NRO_SUCURSAL, DESC_SUCURSAL FROM LAKERBIS.LOCALES_LAKERS.DBO.SUCURSALES_LAKERS  WHERE CANAL = 'EXTERIOR' ";
        }else{
            // HABILITADO_CONT: visible en contabilidad aunque el local esté deshabilitado (ej. pasó a franquicia)
            $sql = "SELECT NRO_SUCURSAL, DESC_SUCURSAL FROM LAKERBIS.LOCALES_LAKERS.DBO.SUCURSALES_LAKERS WHERE CANAL = 'PROPIOS' AND HABILITADO_CONT = 1 ";
        }

        if($orderByName == true){
            $sql = $sql."ORDER BY DESC_SUCURSAL";
        }else{
            $sql = $sql."ORDER BY NRO_SUCURSAL"; 
        }    

        $cid = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->cid_central;
        $stmt = sqlsrv_query($cid, $sql);

        try{
            $rows = array();
            while ($v = sqlsrv_fetch_array($stmt)) {
                $rows[] = $v;
            }
            return $rows;
        } catch (\Throwable $th){
            print_r($th);
        }
    }

    public function actualizarValor ($id, $importeControl, $verificado = null, $observaciones = null)
    {
        $importeControl = str_replace(' ', '', $importeControl);
        $tabla = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'uy') ? "RO_T_VENTA_DIARIA_SUCURSALES_UY" : "RO_T_VENTA_DIARIA_SUCURSALES";

        $sql = "UPDATE ".$this->cid->prefix.$tabla." SET IMPORTE_\$_FISICO = '$importeControl', VERIFICADO = $verificado, FECHA_MODIF = GETDATE(), OBSERVACIONES = '$observaciones' WHERE ID = $id";

        try{
            $stmt = sqlsrv_query($this->cid_locales, $sql);
            return $stmt;
        } catch (\Throwable $th){
            print_r($th);
        }
    }

    public function marcarFacturado ($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto, $leyenda, $factura, $control) 
    {
        try {
            $conexion = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->conexion;
            
            // Verificamos si existe el registro
            $sqlCheck = "SELECT COUNT(*) as count FROM RO_T_GASTOS_CAJA_SUCURSALES WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ?";
            $params = array($nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta);
            $stmt = sqlsrv_query($conexion, $sqlCheck, $params);
            
            if ($stmt === false) {
                throw new Exception("Error checking record existence");
            }
            
            $row = sqlsrv_fetch_array($stmt);
            
            if ($row['count'] > 0) {
                // El registro existe, actualizamos
                $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES SET FACTURA = ? WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ?";
                $params = array($factura, $nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta);
            } else {
            
                $fechaSQL = DateTime::createFromFormat('d/m/Y', $fecha)->format('Y-m-d');
                $sql = "INSERT INTO RO_T_GASTOS_CAJA_SUCURSALES (FECHA, NRO_SUCURSAL, TIPO_COMP, N_COMP, COD_CUENTA, CUENTA, MONTO, LEYENDA, FACTURA, CONTROL) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $params = array($fechaSQL, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto, $leyenda, $factura, $control);
            }
            
            $stmt = sqlsrv_query($conexion, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en marcarFacturado: " . print_r($errors, true));
                throw new Exception("Error executing SQL");
            }
            
            return $stmt;
            
        } catch (\Throwable $th){
            error_log("Exception en marcarFacturado: " . $th->getMessage());
            throw $th;
        }
    }

    public function uncheckFactura ($nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $monto)
    {
        try {
            $conexion = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->conexion;
            
            $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES SET FACTURA = 0 WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ? AND MONTO = ?";
            $params = array($nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta, $monto);
            
            $stmt = sqlsrv_query($conexion, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en uncheckFactura: " . print_r($errors, true));
                return false;
            }
            
            return true;
        } catch (\Throwable $th){
            error_log("Exception en uncheckFactura: " . $th->getMessage());
            return false;
        }
    }

    public function marcarControlado ($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto, $leyenda, $factura, $control, $observaciones) 
    {
        try {
            $conexion = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->conexion;
            
            // Verificamos si existe el registro
            $sqlCheck = "SELECT COUNT(*) as count FROM RO_T_GASTOS_CAJA_SUCURSALES WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ?";
            $params = array($nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta);
            $stmt = sqlsrv_query($conexion, $sqlCheck, $params);
            
            if ($stmt === false) {
                throw new Exception("Error checking record existence");
            }
            
            $row = sqlsrv_fetch_array($stmt);
            
            if ($row['count'] > 0) {
                // El registro existe, actualizamos
                $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES SET CONTROL = ?, FECHA_CONTROL = GETDATE(), OBSERVACIONES = ? WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ?";
                $params = array($control, $observaciones, $nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta);
            } else {
                $fechaSQL = DateTime::createFromFormat('d/m/Y', $fecha)->format('Y-m-d');
                // El registro no existe, lo insertamos
                $sql = "INSERT INTO RO_T_GASTOS_CAJA_SUCURSALES (FECHA, NRO_SUCURSAL, TIPO_COMP, N_COMP, COD_CUENTA, CUENTA, MONTO, LEYENDA, FACTURA, CONTROL, FECHA_CONTROL, USUARIO, OBSERVACIONES) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), '', ?)";
                $params = array($fechaSQL, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto, $leyenda, $factura, $control, $observaciones);
            }
            
            $stmt = sqlsrv_query($conexion, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en marcarControlado: " . print_r($errors, true));
                throw new Exception("Error executing SQL");
            }
            
            return $stmt;
            
        } catch (\Throwable $th){
            error_log("Exception en marcarControlado: " . $th->getMessage());
            throw $th;
        }
    }

    public function uncheckControl ($nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $monto) {
        try {
            $conexion = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->conexion;
            
            $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES SET CONTROL = 0 WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ? AND MONTO = ?";
            $params = array($nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta, $monto);
            
            $stmt = sqlsrv_query($conexion, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en uncheckControl: " . print_r($errors, true));
                return false;
            }
            
            return true;
        } catch (\Throwable $th){
            error_log("Exception en uncheckControl: " . $th->getMessage());
            return false;
        }
    }

    public function marcarRecibido($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto, $observaciones) 
    {
        error_log("=== DEBUG marcarRecibido ===");
        error_log("fecha: '$fecha'");
        error_log("nroSucursal: '$nroSucursal'");
        error_log("tipoComprobante: '$tipoComprobante'");
        error_log("nroComprobante: '$nroComprobante'");
        error_log("codCuenta: '$codCuenta'");
        error_log("descripcionCuenta: '$descripcionCuenta'");
        error_log("monto: '$monto'");
        error_log("observaciones: '$observaciones'");

        try {
            // Primero verificamos si existe el registro
            $sqlCheck = "SELECT COUNT(*) as count FROM RO_T_GASTOS_CAJA_SUCURSALES 
                        WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ?";
            
            $params = array($nroComprobante, $nroSucursal, $tipoComprobante);
            $stmt = sqlsrv_query($this->cid_central, $sqlCheck, $params);
            
            if ($stmt === false) {
                throw new Exception("Error checking record existence");
            }
            
            $row = sqlsrv_fetch_array($stmt);
            
            if ($row['count'] > 0) {
                // El registro existe, actualizamos
                $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES 
                        SET RECIBIDO = 1,
                            FECHA_RECIBIDO = GETDATE(),
                            OBSERVACIONES = ?
                        WHERE N_COMP = ? 
                        AND NRO_SUCURSAL = ? 
                        AND TIPO_COMP = ?";
                
                $params = array($observaciones, $nroComprobante, $nroSucursal, $tipoComprobante);
            } else {
                // El registro no existe, lo insertamos
                $sql = "INSERT INTO RO_T_GASTOS_CAJA_SUCURSALES 
                        (FECHA, FECHA_RECIBIDO, NRO_SUCURSAL, TIPO_COMP, N_COMP, COD_CUENTA, CUENTA, MONTO, RECIBIDO, OBSERVACIONES) 
                        VALUES (?, GETDATE(), ?, ?, ?, ?, ?, ?, 1, ?)";
                
                // DEBUG: Verificar parámetros antes de insertar
                error_log("INSERT - codCuenta: '$codCuenta', descripcionCuenta: '$descripcionCuenta'");
                
                $params = array($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto, $observaciones);
            }
            
            $stmt = sqlsrv_query($this->cid_central, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en marcarRecibido: " . print_r($errors, true));
                throw new Exception("Error executing SQL");
            }
            
            $rowsAffected = sqlsrv_rows_affected($stmt);
            error_log("Filas afectadas en marcarRecibido: " . $rowsAffected);
            
            return $rowsAffected > 0;
            
        } catch (\Throwable $th) {
            error_log("Exception en marcarRecibido: " . $th->getMessage());
            error_log($th->getTraceAsString());
            throw $th;
        }
    }

    public function controlTesoreria($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto)
{
    // Debug: Log de los parámetros recibidos
    error_log("=== DEBUG controlTesoreria ===");
    error_log("fecha: '" . $fecha . "'");
    error_log("nroSucursal: '" . $nroSucursal . "'");
    error_log("tipoComprobante: '" . $tipoComprobante . "'");
    error_log("nroComprobante: '" . $nroComprobante . "' (length: " . strlen($nroComprobante) . ")");
    error_log("codCuenta: '" . $codCuenta . "'");
    error_log("descripcionCuenta: '" . $descripcionCuenta . "'");
    error_log("monto: '" . $monto . "'");
    
    // Primero verificamos si existe el registro
    $sqlCheck = "SELECT COUNT(*) as count FROM RO_T_GASTOS_CAJA_SUCURSALES 
                WHERE N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ?";
    
    try {
        $params = array($nroComprobante, $nroSucursal, $tipoComprobante);
        $stmt = sqlsrv_query($this->cid_central, $sqlCheck, $params);
        
        if ($stmt === false) {
            throw new Exception("Error checking record existence");
        }
        
        $row = sqlsrv_fetch_array($stmt);
        
        if ($row['count'] > 0) {
            // El registro existe, actualizamos
            $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES 
                    SET CTROL_TESORERIA = 1, 
                        FECHA_CTROL_TESOR = GETDATE()
                    WHERE N_COMP = ? 
                    AND NRO_SUCURSAL = ? 
                    AND TIPO_COMP = ?";
            
            $params = array($nroComprobante, $nroSucursal, $tipoComprobante);
        } else {
            // El registro no existe, lo insertamos
            $sql = "INSERT INTO RO_T_GASTOS_CAJA_SUCURSALES 
                    (FECHA, NRO_SUCURSAL, TIPO_COMP, N_COMP, COD_CUENTA, CUENTA, MONTO, CTROL_TESORERIA, FECHA_CTROL_TESOR) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1, GETDATE())";
            
            $params = array($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $descripcionCuenta, $monto);
        }
        
        $stmt = sqlsrv_query($this->cid_central, $sql, $params);
        
        if($stmt === false) {
            $errors = sqlsrv_errors();
            error_log("SQL Error: " . print_r($errors, true));
            return false;
        }
        
        $rowsAffected = sqlsrv_rows_affected($stmt);
        error_log("Filas afectadas: " . $rowsAffected);
        
        return $rowsAffected > 0;
        
    } catch (\Throwable $th){
        error_log("Exception: " . print_r($th, true));
        return false;
    }
}
    public function guardarObservaciones ($observaciones, $nroSucursal, $nroComprobante)
    {
        try {
            $conexion = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->conexion;
            
            $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES SET OBSERVACIONES = ? WHERE N_COMP = ? AND NRO_SUCURSAL = ?";
            $params = array($observaciones, $nroComprobante, $nroSucursal);
            
            $stmt = sqlsrv_query($conexion, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en guardarObservaciones: " . print_r($errors, true));
                return false;
            }
            
            return true;
        } catch (\Throwable $th){
            error_log("Exception en guardarObservaciones: " . $th->getMessage());
            return false;
        }
    }
   
    public function traerGastosTesoreria ($desde, $hasta) 
    {
        $sql = "EXEC RO_SP_CARGA_GASTOS_CAJA_SUCURSALES '$desde', '$hasta'";
        
        try{
            $stmt = sqlsrv_query($this->cid_central, $sql);

            $v = [];
            sqlsrv_next_result($stmt);
            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
                $v[] = $row;
            }
            return $v;
        } catch (Exception $e) {
            echo 'Excepción capturada: ',  $e->getMessage(), "\n";
        }
    }

    public function controlarGastosTesoreria ($nroSucursal, $data, $periodo) 
    {
        $sql = "INSERT INTO SJ_CONTROL_GASTOS_TESORERIA (NRO_SUCURSAL,DATA,CHECKEADO,PERIODO) VALUES ($nroSucursal,'$data','1','$periodo')";

        try{
            $stmt = sqlsrv_query($this->cid_central, $sql);
            return true;
        } catch (Exception $e) {
            echo 'Excepción capturada: ',  $e->getMessage(), "\n";
        }
    }

    public function traerGastosTesoreriaCheckeados ($periodo) 
    {
        $sql = "SELECT NRO_SUCURSAL FROM  SJ_CONTROL_GASTOS_TESORERIA WHERE PERIODO = '$periodo'";

        try{
            $stmt = sqlsrv_query($this->cid_central, $sql);

            $v = [];
            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
                $v[] = $row;
            }
            return $v;
        } catch (Exception $e) {
            echo 'Excepción capturada: ',  $e->getMessage(), "\n";
        }
    }
   
    public function traerDatosControlRecepcion ($desde, $hasta, $estado)
    {
        $sql = "SELECT A.*, CASE WHEN C.N_COMP IS NULL THEN 0 ELSE 1 END DESPACHADO, C.FECHA_DESP, A.N_COMP, B.RECIBIDO, B.CTROL_TESORERIA, C.PRECINTO, B.OBSERVACIONES,
                CASE WHEN V.id IS NULL THEN 0 ELSE 1 END AS VINCULADO
        FROM [LAKERBIS].locales_lakers.dbo.RO_V_GASTOS_CAJA_SUCURSALES A
        LEFT JOIN RO_T_GASTOS_CAJA_SUCURSALES B
            ON RTRIM(LTRIM(A.N_COMP)) = RTRIM(LTRIM(B.N_COMP)) COLLATE Latin1_General_BIN AND A.COD_COMP = B.TIPO_COMP COLLATE Latin1_General_BIN AND A.NRO_SUCURS = B.NRO_SUCURSAL
        LEFT JOIN (SELECT FECHA_REG AS FECHA_DESP, B.N_COMP, B.T_COMP, B.NRO_SUCURS, A.PRECINTO
                FROM RO_ENC_GUIA_RETIROS_SUC A
                INNER JOIN RO_EGRESOS_GUIA_RETIROS_SUC B ON A.NRO_REGISTRO = B.NRO_REGISTRO AND A.NRO_SUCURS = B.NRO_SUCURS) C
            ON RTRIM(LTRIM(A.N_COMP)) = RTRIM(LTRIM(C.N_COMP)) COLLATE Latin1_General_BIN AND A.COD_COMP = C.T_COMP COLLATE Latin1_General_BIN AND A.NRO_SUCURS = C.NRO_SUCURS
        LEFT JOIN RO_T_RECIBOS_VINCULADOS V
            ON A.COD_COMP = V.original_cod_comp COLLATE Latin1_General_BIN
            AND RTRIM(LTRIM(A.N_COMP)) = RTRIM(LTRIM(V.original_n_comp)) COLLATE Latin1_General_BIN
            AND  A.NRO_SUCURS = V.NRO_SUCURS
        WHERE A.COD_CTA = '100100'
            AND A.COD_COMP = 'RAF'
            AND ISNULL(A.SITUACION, '') " . ($estado == 'anulados' ? "= 'A'" : "<> 'A'") . "
            AND A.FECHA BETWEEN '$desde' AND '$hasta'
        ORDER BY A.FECHA DESC";

        try{
            $stmt = sqlsrv_query($this->cid_central, $sql);
            if ($stmt === false) {
                error_log("SQL query failed in traerDatosControlRecepcion: " . print_r(sqlsrv_errors(), true));
                error_log("Failing SQL: " . $sql);
                return [];
            }

            $v = [];
            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
                $v[] = $row;
            }
            
            // Aplicar filtro después de obtener los datos
            if($estado != "todos" && $estado != "anulados" && !empty($v)){
                $dataFiltrada = [];
                foreach($v as $gasto){
                    $incluir = false;
                    
                    if($estado == "pendiente_recibir"){
                        $incluir = ($gasto['RECIBIDO'] != 1);
                    } elseif($estado == "pendiente_control"){
                        $incluir = ($gasto['RECIBIDO'] == 1 && $gasto['CTROL_TESORERIA'] != 1);
                    } elseif($estado == "pendiente_cargar"){
                        $incluir = ($gasto['RECIBIDO'] == 1 && $gasto['CTROL_TESORERIA'] == 1 && $gasto['VINCULADO'] != 1);
                    }
                    
                    if($incluir){
                        $dataFiltrada[] = $gasto;
                    }
                }
                $v = $dataFiltrada;
            }
            
            return $v;
        } catch (Exception $e) {
            echo 'Excepción capturada: ',  $e->getMessage(), "\n";
        }
    }
   
    public function contabilizar ($fecha, $nroSucursal, $tipoComprobante, $nroComprobante, $codCuenta, $monto, $contabilizado) 
    {
        try {
            $conexion = (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') ? $this->cid_uy : $this->cid_central;
            
            $sql = "UPDATE RO_T_GASTOS_CAJA_SUCURSALES SET CONTABILIZADA = ? WHERE FECHA = ? AND N_COMP = ? AND NRO_SUCURSAL = ? AND TIPO_COMP = ? AND COD_CUENTA = ? AND MONTO = ?";
            $params = array($contabilizado, $fecha, $nroComprobante, $nroSucursal, $tipoComprobante, $codCuenta, $monto);
            
            $stmt = sqlsrv_query($conexion, $sql, $params);
            
            if ($stmt === false) {
                $errors = sqlsrv_errors();
                error_log("SQL Error en contabilizar: " . print_r($errors, true));
                return false;
            }
            
            return true;
        } catch (Exception $e) {
            error_log('Excepción capturada en contabilizar: ' . $e->getMessage());
            return false;
        }
    }

    // Método para traer gastos de caja con compatibilidad de nomenclatura
    public function traerGastosCajaSucursales ($desde, $hasta, $sucursal, $facturado = null)
    {
        try {
            // UY: mantiene lógica via vista en LAKERBIS
            if (isset($_SESSION['entorno']) && $_SESSION['entorno'] == 'suc_uy') {
                $sql = "SELECT a.*,b.FACTURA, b.CONTROL , b.RECIBIDO, b.FECHA_RECIBIDO,b.CONTABILIZADA,b.AUTORIZADO,b.FECHA_AUTORIZADO,
                (CASE WHEN c.FECHA_GUARDADO IS NOT NULL THEN 1 ELSE 0 END) guardado
                FROM [LAKERBIS].SUCURSALES_URUGUAY.dbo.RO_V_GASTOS_CAJA_SUCURSALES a 
                LEFT JOIN RO_T_GASTOS_CAJA_SUCURSALES b on REPLACE(a.N_COMP, ' ', '') = REPLACE (b.N_COMP, ' ', '') collate Latin1_General_BIN 
                AND A.NRO_SUCURS = B.NRO_SUCURSAL AND A.COD_COMP = B.TIPO_COMP collate Latin1_General_BIN AND A.COD_CTA = B.COD_CUENTA 
                LEFT JOIN SJ_EGRESOS_DE_CAJA_GUARDADO c on LTRIM(RTRIM(a.N_COMP)) = LTRIM(RTRIM(c.N_COMP)) collate Latin1_General_BIN 
                AND A.NRO_SUCURS = C.NRO_SUCURSAL AND A.COD_CTA = C.COD_CTA 
                AND (
                    (A.COD_COMP = C.COD_COMP COLLATE Latin1_General_BIN AND C.COD_COMP IS NOT NULL AND C.COD_COMP != '') 
                    OR ((C.COD_COMP IS NULL OR C.COD_COMP = '') AND YEAR(A.FECHA) = YEAR(C.FECHA_GUARDADO))
                )
                AND c.NRO_SUCURSAL = '$sucursal'
                WHERE a.FECHA BETWEEN '$desde' AND '$hasta' AND a.NRO_SUCURS = '$sucursal'";

                if ($facturado == true) $sql .= " AND b.FACTURA = 1 AND b.CONTROL = 1";
                $sql .= " ORDER BY FECHA ASC;";

                $stmt = sqlsrv_query($this->cid_uy, $sql);
                if ($stmt === false) {
                    error_log("SQL Error en traerGastosCajaSucursales UY: " . print_r(sqlsrv_errors(), true));
                    return [];
                }
                $v = [];
                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $v[] = $row;
                return $v;
            }

            // ARG: leer directamente de la base local via OPENQUERY (evita depender de replicación)
            $nroSucursalInt = (int)$sucursal;
            $sucursalEsc    = str_replace("'", "''", $sucursal);

            // Usar cid_central con prefijo LAKERBIS igual que traerLocales()
            $sqlSucursal = "SELECT TOP 1 BASE_NOMBRE, CONEXION_DNS
                            FROM LAKERBIS.LOCALES_LAKERS.DBO.SUCURSALES_LAKERS
                            WHERE NRO_SUCURSAL = $nroSucursalInt
                              AND CANAL IN ('PROPIOS', 'EXTERIOR') AND HABILITADO_CONT = 1";

            $stmtSuc = sqlsrv_query($this->cid_central, $sqlSucursal);
            if (!$stmtSuc) {
                error_log("traerGastosCajaSucursales: error query sucursal NRO=$nroSucursalInt - " . print_r(sqlsrv_errors(), true));
                return [];
            }
            $rowSuc = sqlsrv_fetch_array($stmtSuc, SQLSRV_FETCH_ASSOC);
            if (!$rowSuc) {
                error_log("traerGastosCajaSucursales: no se encontró sucursal NRO=$nroSucursalInt");
                return [];
            }

            // OPENQUERY necesita correr sobre 'locales' (donde están los linked servers de sucursales)
            $cid_openquery = $this->cid->conectar('locales');

            $baseNombre = '[' . str_replace(']', ']]', $rowSuc['BASE_NOMBRE']) . ']';
            $dnsQuoted  = '[' . str_replace(']', ']]', $rowSuc['CONEXION_DNS'])  . ']';

            // --- Fuente 1: OPENQUERY local (datos frescos, no depende de replicación) ---
            $sqlOQ = "
                SELECT a.*, b.FACTURA, b.CONTROL, b.RECIBIDO, b.FECHA_RECIBIDO,
                       b.CONTABILIZADA, b.AUTORIZADO, b.FECHA_AUTORIZADO,
                       (CASE WHEN c.FECHA_GUARDADO IS NOT NULL THEN 1 ELSE 0 END) guardado
                FROM (
                    SELECT '$sucursalEsc' AS NRO_SUCURS, FECHA, COD_COMP, N_COMP, COD_CTA,
                           DESC_CUENTA, MONTO, USUARIO, LEYENDA
                    FROM OPENQUERY($dnsQuoted, '
                        SELECT
                            CAST(A.FECHA AS DATE) FECHA,
                            A.COD_COMP,
                            A.N_COMP,
                            A.COD_CTA,
                            C.DESCRIPCIO AS DESC_CUENTA,
                            CAST(A.MONTO AS FLOAT) AS MONTO,
                            UPPER(B.USUARIO) AS USUARIO,
                            ISNULL(NULLIF(A.LEYENDA, ''''),
                                (SELECT TOP 1 LEYENDA FROM $baseNombre.dbo.SBA05 x2
                                 WHERE x2.N_COMP = A.N_COMP AND x2.COD_COMP = A.COD_COMP
                                   AND x2.LEYENDA <> '''' AND x2.LEYENDA IS NOT NULL)
                            ) AS LEYENDA
                        FROM $baseNombre.dbo.SBA05 A
                        INNER JOIN $baseNombre.dbo.SBA04 B
                            ON A.N_COMP = B.N_COMP AND A.COD_COMP = B.COD_COMP
                        INNER JOIN $baseNombre.dbo.SBA01 C
                            ON A.COD_CTA = C.COD_CTA
                        WHERE A.FECHA BETWEEN ''$desde'' AND ''$hasta''
                          AND A.D_H = ''D''
                          AND A.COD_CTA LIKE ''5%''
                          AND A.COD_CTA NOT IN (''522400'')
                    ')
                ) a
                LEFT JOIN [XL-TANGO].LAKER_SA.dbo.RO_T_GASTOS_CAJA_SUCURSALES b
                    ON REPLACE(a.N_COMP, ' ', '') = REPLACE(b.N_COMP, ' ', '') COLLATE Latin1_General_BIN
                    AND a.NRO_SUCURS = b.NRO_SUCURSAL
                    AND a.COD_COMP  = b.TIPO_COMP COLLATE Latin1_General_BIN
                    AND a.COD_CTA   = b.COD_CUENTA
                LEFT JOIN [XL-TANGO].LAKER_SA.dbo.SJ_EGRESOS_DE_CAJA_GUARDADO c
                    ON LTRIM(RTRIM(a.N_COMP)) = LTRIM(RTRIM(c.N_COMP)) COLLATE Latin1_General_BIN
                    AND a.NRO_SUCURS = c.NRO_SUCURSAL
                    AND a.COD_CTA   = c.COD_CTA
                    AND (
                        (a.COD_COMP = c.COD_COMP COLLATE Latin1_General_BIN AND c.COD_COMP IS NOT NULL AND c.COD_COMP != '')
                        OR ((c.COD_COMP IS NULL OR c.COD_COMP = '') AND YEAR(a.FECHA) = YEAR(c.FECHA_GUARDADO))
                    )
                    AND c.NRO_SUCURSAL = '$sucursalEsc'
            ";

            if ($facturado == true) $sqlOQ .= " WHERE b.FACTURA = 1 AND b.CONTROL = 1";

            $resultado = [];
            $keysOQ    = [];

            $stmtOQ = sqlsrv_query($cid_openquery, $sqlOQ);
            if ($stmtOQ !== false) {
                while ($row = sqlsrv_fetch_array($stmtOQ, SQLSRV_FETCH_ASSOC)) {
                    $key = trim($row['N_COMP']) . '|' . $row['COD_COMP'] . '|' . $row['COD_CTA'];
                    $resultado[$key] = $row;
                    $keysOQ[$key]    = true;
                }
            } else {
                error_log("SQL Error OPENQUERY en traerGastosCajaSucursales (sucursal=$sucursal): " . print_r(sqlsrv_errors(), true));
            }

            // --- Fuente 2: LAKERBIS (datos históricos ya replicados) ---
            $sqlLK = "SELECT a.*,b.FACTURA, b.CONTROL, b.RECIBIDO, b.FECHA_RECIBIDO,
                b.CONTABILIZADA, b.AUTORIZADO, b.FECHA_AUTORIZADO,
                (CASE WHEN c.FECHA_GUARDADO IS NOT NULL THEN 1 ELSE 0 END) guardado
                FROM [LAKERBIS].locales_lakers.dbo.RO_V_GASTOS_CAJA_SUCURSALES a
                LEFT JOIN RO_T_GASTOS_CAJA_SUCURSALES b
                    ON REPLACE(a.N_COMP, ' ', '') = REPLACE(b.N_COMP, ' ', '') COLLATE Latin1_General_BIN
                    AND a.NRO_SUCURS = b.NRO_SUCURSAL AND a.COD_COMP = b.TIPO_COMP COLLATE Latin1_General_BIN AND a.COD_CTA = b.COD_CUENTA
                LEFT JOIN SJ_EGRESOS_DE_CAJA_GUARDADO c
                    ON LTRIM(RTRIM(a.N_COMP)) = LTRIM(RTRIM(c.N_COMP)) COLLATE Latin1_General_BIN
                    AND a.NRO_SUCURS = c.NRO_SUCURSAL AND a.COD_CTA = c.COD_CTA
                    AND (
                        (a.COD_COMP = c.COD_COMP COLLATE Latin1_General_BIN AND c.COD_COMP IS NOT NULL AND c.COD_COMP != '')
                        OR ((c.COD_COMP IS NULL OR c.COD_COMP = '') AND YEAR(a.FECHA) = YEAR(c.FECHA_GUARDADO))
                    )
                    AND c.NRO_SUCURSAL = '$sucursal'
                WHERE a.FECHA BETWEEN '$desde' AND '$hasta' AND a.NRO_SUCURS = '$sucursal'";

            if ($facturado == true) $sqlLK .= " AND b.FACTURA = 1 AND b.CONTROL = 1";

            $stmtLK = sqlsrv_query($this->conexion, $sqlLK);
            if ($stmtLK !== false) {
                while ($row = sqlsrv_fetch_array($stmtLK, SQLSRV_FETCH_ASSOC)) {
                    $key = trim($row['N_COMP']) . '|' . $row['COD_COMP'] . '|' . $row['COD_CTA'];
                    // Solo agregar si NO está ya en OPENQUERY (para no pisar datos frescos)
                    if (!isset($keysOQ[$key])) {
                        $resultado[$key] = $row;
                    }
                }
            } else {
                error_log("SQL Error LAKERBIS en traerGastosCajaSucursales (sucursal=$sucursal): " . print_r(sqlsrv_errors(), true));
            }

            // Ordenar por fecha ascendente
            $v = array_values($resultado);
            usort($v, function($a, $b) {
                $fa = ($a['FECHA'] instanceof \DateTime) ? $a['FECHA']->getTimestamp() : strtotime($a['FECHA']);
                $fb = ($b['FECHA'] instanceof \DateTime) ? $b['FECHA']->getTimestamp() : strtotime($b['FECHA']);
                return $fa - $fb;
            });

            return $v;

        } catch (Exception $e) {
            echo 'Excepción capturada: ',  $e->getMessage(), "\n";
        }
    }

    public function traerRecibosParaVincular($searchTerm = '')
    {
        $sql = "
            SELECT
                CAST(s.FECHA AS DATE) AS FECHA,
                s.COD_COMP,
                s.N_COMP,
				CASE WHEN s.COD_CTA = '100901' THEN CAST(s.CANT_MONE AS FLOAT)
				     ELSE CAST(s.CANT_MONE AS FLOAT) END AS CANT_MONE,
                s.LEYENDA,
                s.COD_CTA
            FROM SBA05 s
            LEFT JOIN RO_T_RECIBOS_VINCULADOS v
                ON s.COD_COMP = v.vinculado_cod_comp collate Latin1_General_BIN
                AND s.N_COMP = v.vinculado_n_comp collate Latin1_General_BIN
            WHERE
                s.COD_CTA IN ('100101','100901')
                AND s.FECHA >= GETDATE() - 30
                AND s.D_H = 'D'
                AND v.id IS NULL 
        ";

        $params = [];
        if (!empty($searchTerm)) {
            $sql .= " AND (s.N_COMP LIKE ? OR s.LEYENDA LIKE ?)";
            $searchTermWithWildcards = '%' . $searchTerm . '%';
            $params[] = $searchTermWithWildcards;
            $params[] = $searchTermWithWildcards;
        }

        $sql .= " ORDER BY s.FECHA DESC";

        try {
            $stmt = sqlsrv_query($this->cid_central, $sql, $params);
            if ($stmt === false) {
                // Manejo de errores de SQL Server
                $errors = sqlsrv_errors();
                error_log("Error en la consulta SQL de traerRecibosParaVincular: " . print_r($errors, true));
                return []; // Retornar un array vacío en caso de error
            }

            $v = [];
            while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $v[] = $row;
            }
            return $v;
        } catch (Exception $e) {
            error_log('Excepción capturada en traerRecibosParaVincular: ' . $e->getMessage());
            return []; // Retornar un array vacío en caso de excepción
        }
    }

    public function vincularReciboDb($original_cod_comp, $original_n_comp, $vinculado_cod_comp, $vinculado_n_comp, $usuario, $nro_sucursal = null)
    {
        $sql = "
            INSERT INTO RO_T_RECIBOS_VINCULADOS
                (original_cod_comp, original_n_comp, vinculado_cod_comp, vinculado_n_comp, usuario, NRO_SUCURS)
            VALUES
                (?, ?, ?, ?, ?, ?)
        ";

        $params = array($original_cod_comp, $original_n_comp, $vinculado_cod_comp, $vinculado_n_comp, $usuario, $nro_sucursal);

        try {
            $stmt = sqlsrv_prepare($this->cid_central, $sql, $params);
            if (!$stmt) {
                $errors = sqlsrv_errors();
                error_log("Error en la preparación de la consulta de vincularReciboDb: " . print_r($errors, true));
                return false;
            }

            if (sqlsrv_execute($stmt)) {
                return true;
            } else {
                $errors = sqlsrv_errors();
                error_log("Error en la ejecución de la consulta de vincularReciboDb: " . print_r($errors, true));
                return false;
            }
        } catch (Exception $e) {
            error_log('Excepción capturada en vincularReciboDb: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Detalle por comprobante de la cobranza de un día, con la misma lógica que
     * RO_SP_VENTA_DIARIA_SUCURSALES_ACTUALIZAR (CTA29 por cuenta de tesorería + EFECTIVO / PROMO BANCO de las NC con VISA/ICBC).
     * Los movimientos cuya cuenta no cae en ningún medio de pago vuelven con MEDIO_PAGO NULL:
     * el SP los calcula pero nunca los graba, así que se muestran para detectarlos.
     */
    public function traerDetalleCobranzaDia($nroSucursal, $fecha)
    {
        $p = $this->cid->prefix;
        $sucursalEmpresa = "LEFT JOIN {$p}SUCURSAL S
                ON (A.NRO_SUCURS = 0 AND S.ID_SUCURSAL = (SELECT EMPRESA.ID_SUCURSAL FROM {$p}EMPRESA EMPRESA))
                OR A.NRO_SUCURS = S.NRO_SUCURSAL";

        $sql = "
            SELECT X.MEDIO_PAGO, X.COD_CTA, X.T_COMP, X.N_COMP, X.IMPORTE, X.COTIZACION_TC
            FROM (
                SELECT S.NRO_SUCURSAL, A.T_COMP, A.N_COMP,
                    CASE
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100190' THEN 'GO CUOTAS'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100193' THEN 'MODO QR'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100194' THEN 'CUENTA DNI'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100198' THEN 'MERCADO PAGO QR'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100195' THEN 'MERCADO PAGO'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100199' THEN 'MERCADO PAGO'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100900' THEN 'DOLARES'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100910' THEN 'EUROS'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100800' THEN 'BONUS SHOPPING'
                        WHEN CT.COD_CTA_CUENTA_TESORERIA = '100850' THEN 'BONUS SHOPPING'
                        WHEN CT.TIPO = 'T' THEN 'TARJETA'
                        WHEN CT.TIPO = 'O' THEN 'EFECTIVO'
                    END AS MEDIO_PAGO,
                    ISNULL(B.COD_CTA, C.COD_CTA) AS COD_CTA,
                    CASE WHEN A.T_COMP LIKE 'NC%' THEN C.MONTO * -1 ELSE B.MONTO END AS IMPORTE,
                    CASE WHEN A.T_COMP LIKE 'NC%' THEN C.COTIZACION_TC ELSE B.COTIZACION_TC END AS COTIZACION_TC
                FROM {$p}CTA02 A
                LEFT JOIN (
                    SELECT COD_COMP, N_COMP, NRO_SUCURS, COD_CTA,
                        CASE WHEN COD_CTA IN ('100900','100910') THEN CANT_MONE ELSE MONTO END AS MONTO,
                        CASE WHEN COD_CTA IN ('100900','100910') THEN COTIZ_MONE ELSE NULL END AS COTIZACION_TC
                    FROM {$p}CTA29
                    WHERE D_H = 'D' AND COD_COMP = 'FAC' AND CONCILIADO != 1
                ) B ON A.T_COMP = B.COD_COMP AND A.N_COMP = B.N_COMP AND A.NRO_SUCURS = B.NRO_SUCURS
                LEFT JOIN (
                    SELECT COD_COMP, N_COMP, NRO_SUCURS, COD_CTA,
                        CASE WHEN COD_CTA IN ('100900','100910') THEN CANT_MONE ELSE MONTO END AS MONTO,
                        CASE WHEN COD_CTA IN ('100900','100910') THEN COTIZ_MONE ELSE NULL END AS COTIZACION_TC
                    FROM {$p}CTA29
                    WHERE D_H = 'H' AND COD_COMP = 'NCR' AND NRO_SUCURS != 1
                ) C ON A.T_COMP = C.COD_COMP AND A.N_COMP = C.N_COMP AND A.NRO_SUCURS = C.NRO_SUCURS
                LEFT JOIN {$p}CTA_CUENTA_TESORERIA CT
                    ON CT.COD_CTA_CUENTA_TESORERIA = B.COD_CTA OR CT.COD_CTA_CUENTA_TESORERIA = C.COD_CTA
                {$sucursalEmpresa}
                WHERE A.FECHA_EMIS >= ? AND A.FECHA_EMIS < DATEADD(DAY, 1, ?) AND A.ESTADO <> 'ANU'

                UNION ALL

                SELECT S.NRO_SUCURSAL, A.T_COMP, A.N_COMP, 'EFECTIVO', NULL, A.IMPORTE, NULL
                FROM {$p}CTA02 A
                INNER JOIN (
                    SELECT T_COMP, N_COMP, NRO_SUCURS FROM {$p}CTA03
                    WHERE COD_ARTICU LIKE '%VISA%' OR COD_ARTICU LIKE '%ICBC%'
                    GROUP BY T_COMP, N_COMP, NRO_SUCURS
                ) V ON A.NRO_SUCURS = V.NRO_SUCURS AND A.N_COMP = V.N_COMP AND A.T_COMP = V.T_COMP
                {$sucursalEmpresa}
                WHERE A.FECHA_EMIS >= ? AND A.FECHA_EMIS < DATEADD(DAY, 1, ?) AND A.T_COMP LIKE 'N%'

                UNION ALL

                SELECT S.NRO_SUCURSAL, A.T_COMP, A.N_COMP, 'PROMO BANCO', NULL, -A.IMPORTE, NULL
                FROM {$p}CTA02 A
                INNER JOIN (
                    SELECT T_COMP, N_COMP, NRO_SUCURS FROM {$p}CTA03
                    WHERE COD_ARTICU LIKE '%VISA%' OR COD_ARTICU LIKE '%ICBC%'
                    GROUP BY T_COMP, N_COMP, NRO_SUCURS
                ) V ON A.NRO_SUCURS = V.NRO_SUCURS AND A.N_COMP = V.N_COMP AND A.T_COMP = V.T_COMP
                {$sucursalEmpresa}
                WHERE A.FECHA_EMIS >= ? AND A.FECHA_EMIS < DATEADD(DAY, 1, ?) AND A.T_COMP LIKE 'N%'
            ) X
            WHERE X.IMPORTE IS NOT NULL AND X.NRO_SUCURSAL = ?
            ORDER BY X.MEDIO_PAGO, X.COD_CTA, X.T_COMP, X.N_COMP";

        $params = [$fecha, $fecha, $fecha, $fecha, $fecha, $fecha, (int)$nroSucursal];
        $stmt = sqlsrv_query($this->cid_locales, $sql, $params);
        if ($stmt === false) {
            throw new Exception('Error al traer el detalle de cobranza: ' . print_r(sqlsrv_errors(), true));
        }

        $rows = [];
        while ($v = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $rows[] = $v;
        }
        return $rows;
    }

    /**
     * Descripción de las cuentas de tesorería (cod => descripción).
     * Se toma la primera columna DESC* del maestro para no depender del nombre exacto.
     */
    public function traerDescripcionCuentasTesoreria(array $codigos)
    {
        $codigos = array_values(array_unique(array_filter($codigos)));
        if (empty($codigos)) {
            return [];
        }

        $marcas = implode(',', array_fill(0, count($codigos), '?'));
        $sql = "SELECT * FROM {$this->cid->prefix}CTA_CUENTA_TESORERIA WHERE COD_CTA_CUENTA_TESORERIA IN ($marcas)";
        $stmt = sqlsrv_query($this->cid_locales, $sql, $codigos);
        if ($stmt === false) {
            error_log('Error al traer cuentas de tesorería: ' . print_r(sqlsrv_errors(), true));
            return [];
        }

        $descripciones = [];
        while ($v = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $desc = '';
            foreach ($v as $columna => $valor) {
                if (stripos($columna, 'DESC') === 0) {
                    $desc = trim((string)$valor);
                    break;
                }
            }
            $descripciones[trim($v['COD_CTA_CUENTA_TESORERIA'])] = $desc;
        }
        return $descripciones;
    }

    /**
     * Filas de RO_T_VENTA_DIARIA_SUCURSALES de una sucursal en un rango (todos los medios de pago)
     */
    public function traerVentaDiariaRango($nroSucursal, $desde, $hasta)
    {
        $sql = "SELECT ID, FECHA, MEDIO_PAGO, IMPORTE_\$_SISTEMA AS IMPORTE_SISTEMA, COTIZACION_TC, VERIFICADO
                FROM {$this->cid->prefix}RO_T_VENTA_DIARIA_SUCURSALES
                WHERE NRO_SUCURSAL = ? AND FECHA BETWEEN ? AND ?
                ORDER BY FECHA, MEDIO_PAGO";
        $stmt = sqlsrv_query($this->cid_locales, $sql, [(int)$nroSucursal, $desde, $hasta]);
        if ($stmt === false) {
            throw new Exception('Error al traer la venta diaria: ' . print_r(sqlsrv_errors(), true));
        }

        $rows = [];
        while ($v = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $rows[] = $v;
        }
        return $rows;
    }

    /**
     * Recalcula el $ SISTEMA con RO_SP_VENTA_DIARIA_SUCURSALES_ACTUALIZAR.
     * El SP solo actualiza filas existentes y no toca las verificadas.
     */
    public function reprocesarVentaDiaria($nroSucursal, $desde, $hasta)
    {
        $sql = "EXEC {$this->cid->prefix}RO_SP_VENTA_DIARIA_SUCURSALES_ACTUALIZAR @FECHA_DESDE = ?, @FECHA_HASTA = ?, @NRO_SUCURSAL = ?";
        $stmt = sqlsrv_query($this->cid_locales, $sql, [$desde, $hasta, (int)$nroSucursal], ['QueryTimeout' => 300]);
        if ($stmt === false) {
            throw new Exception('Error al reprocesar: ' . print_r(sqlsrv_errors(), true));
        }
        // Consumir todos los resultados para que el SP termine antes de seguir
        while (sqlsrv_next_result($stmt)) {
        }
        return true;
    }
}