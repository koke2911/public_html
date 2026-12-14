<?php

namespace App\Controllers\Consumo;

use App\Models\Consumo\Md_metros;
use App\Controllers\BaseController;
use App\Models\Configuracion\Md_apr;
use App\Models\Formularios\Md_socios;
use App\Models\Consumo\Md_metros_traza;
use App\Models\Formularios\Md_subsidios;
use App\Models\Formularios\Md_arranques;
use App\Models\Configuracion\Md_costo_metros;
use App\Models\Formularios\Md_convenio_detalle;
use App\Models\Formularios\Md_repactaciones_detalle;
use App\Models\Consumo\Md_lecturas_archivos;

class Ctrl_lecturas_sector extends BaseController {

  protected $metros;
  protected $metros_traza;
  protected $costo_metros;
  protected $convenio_detalle;
  protected $repactaciones_detalle;
  protected $socios;
  protected $apr;
  protected $subsidios;
  protected $arranques;
  protected $sesión;
  protected $db;

  protected $validation;
  protected $validacion_datos;
  protected $validacion_id_socio;
  protected $lecturas_archivos;

  public function __construct() {
    $this->metros                = new Md_metros();
    $this->metros_traza          = new Md_metros_traza();
    $this->costo_metros          = new Md_costo_metros();
    $this->convenio_detalle      = new Md_convenio_detalle();
    $this->repactaciones_detalle = new Md_repactaciones_detalle();
    $this->socios                = new Md_socios();
    $this->apr                   = new Md_apr();
    $this->subsidios             = new Md_subsidios();
    $this->arranques             = new Md_arranques();
    $this->sesión                = session();
    $this->db                    = \Config\Database::connect();
    $this->validation            = \Config\Services::validation();
    $this->lecturas_archivos     = new Md_lecturas_archivos();

    $this->validacion_datos = [
     "id_metros"         => [
      "label"  => "ID. Metros",
      "rules"  => "integer",
      "errors" => [
       "integer" => "{field} debe ser un campo numérico"
      ]
     ],
     "id_socio"          => [
      "label"  => "ID. Socio",
      "rules"  => "required|integer",
      "errors" => [
       "required" => "{field} no se está enviando, reincie el formulario",
       "integer"  => "Id. Socio debe ser un campo numérico"
      ]
     ],
     "mes_consumo"       => [
      "label"  => "Mes de Consumo",
      "rules"  => "required",
      "errors" => [
       "required" => "El campo {field} es obligatorio"
      ]
     ],
     "fecha_vencimiento" => [
      "label"  => "Fecha Vencimiento del Pago",
      "rules"  => "required",
      "errors" => [
       "required" => "El campo {field} es obligatorio"
      ]
     ],
     "lectura_actual"    => [
      "label"  => "Lectura Actual",
      "rules"  => "required|numeric",
      "errors" => [
       "required" => "El campo {field} es obligatorio",
       "numeric"  => "El campo {field} debe ser numérico"
      ]
     ],
     "lectura_anterior"  => [
      "label"  => "Lectura Anterior",
      "rules"  => "required|numeric",
      "errors" => [
       "required" => "El campo {field} es obligatorio",
       "numeric"  => "El campo {field} debe ser numérico"
      ]
     ]
    ];

    $this->validacion_id_socio = [
     "id_socio" => [
      "label"  => "ID. Socio",
      "rules"  => "required|integer",
      "errors" => [
       "required" => "{field} no se está enviando, reincie el formulario",
       "integer"  => "Id. Socio debe ser un campo numérico"
      ]
     ]
    ];
  }

  public function validar_sesion() {
    if (!$this->sesión->has("id_usuario_ses")) {
      echo "La sesión expiró, actualice el sitio web con F5";
      exit();
    }
  }

  public function datatable_lecturas_sector($datosBusqueda) {
    $this->validar_sesion();
    define("ELIMINADO", 0);

    $datosBusqueda = json_decode($datosBusqueda, TRUE);

    $id_sector   = $datosBusqueda["id_sector"];
    $mes_consumo = $datosBusqueda["mes_consumo"];

    $datatable_lecturas_sector = $this->socios
      ->select("socios.id as id_socio")
      ->select("mt.id as id_metros")
      ->select("ifnull(socios.ruta, 'No registrada') as ruta")
      ->select("socios.rol as rol_socio")
      ->select("concat(socios.nombres, ' ', socios.ape_pat, ' ', socios.ape_mat) as socio")
      ->select("m.numero as n_medidor")
      ->select("case when mt.consumo_anterior is null then
                    (select 
                        max(mt2.consumo_actual)
                    from 
                        metros mt2 
                    where 
                        mt2.id_socio = socios.id and mt2.id=(select max(m2.id) from metros m2 where m2.id_socio = socios.id and m2.estado <> 0))
                else mt.consumo_anterior end as lectura_anterior")
      ->select("ifnull(mt.consumo_actual, '') as lectura_actual")
      ->join("arranques a", "a.id_socio = socios.id")
      ->join("medidores m", "a.id_medidor = m.id")
      ->join("apr_cargo_fijo cf", "cf.id_apr = socios.id_apr and cf.id_diametro=m.id_diametro and cf.tarifa=a.tarifa")
      ->join("metros mt", "mt.id_socio = socios.id and date_format(mt.fecha_ingreso, '%m-%Y') = '$mes_consumo'", "left")
      ->where("a.id_sector", $id_sector)
      ->orderBy("CAST(TRIM(socios.rol) AS UNSIGNED)", "ASC")
      ->findAll();

    $salida = ["data" => $datatable_lecturas_sector];

    return json_encode($salida);
  }

  public function ingresar_lectura_sector() {
    $this->validar_sesion();
    if ($this->request->getMethod() == "post" && $this->validate($this->validacion_datos)) {
      define("INGRESO_METROS", 1);
      define("MODIFICAR_METROS", 2);

      define("OK", 1);
      define("ACTIVO", 1);

      define("T_MEDIO", 2);

      $fecha      = date("Y-m-d H:i:s");
      $id_usuario = $this->sesión->id_usuario_ses;
      $id_apr     = $this->sesión->id_apr_ses;

      $id_metros         = $this->request->getPost("id_metros");
      $id_socio          = $this->request->getPost("id_socio");
      $mes_consumo       = "01-" . $this->request->getPost("mes_consumo");
      $fecha_vencimiento = $this->request->getPost("fecha_vencimiento");
      $lectura_actual    = $this->request->getPost("lectura_actual");
      $lectura_anterior  = $this->request->getPost("lectura_anterior");
      $tipo_facturacion  = $this->request->getPost("tipo_facturacion");

      if (intval($lectura_anterior) > intval($lectura_actual)) {
        $respuesta = [
         "estado"  => "Error",
         "mensaje" => "Lectura anterior no puede ser mayor a lectura actual"
        ];

        return json_encode($respuesta);
      }

     
      $estado_subsidio=1;
      
      $datosSubsidio             = $this->subsidios
       ->select("p.glosa as porcentaje")
       ->join("porcentajes p", "subsidios.id_porcentaje = p.id")
       ->where("id_socio", $id_socio)
       ->where("subsidios.estado",$estado_subsidio)
       ->first();

      if ($datosSubsidio["porcentaje"]=='50%') {
         $datosApr = $this->apr->select("tope_subsidio50 as tope_subsidio")
                  ->where("id", $id_apr)
                  ->first();
        
      }else{
         $datosApr = $this->apr->select("tope_subsidio")
                  ->where("id", $id_apr)
                  ->first();
      }


      $datosCargoFijo            = $this->arranques
       ->select("cf.cargo_fijo")
       ->select("m.id_diametro")
       ->select("arranques.monto_alcantarillado as alcantarillado")
       ->select("arranques.monto_cuota_socio as cuota_socio")
       ->select("arranques.monto_otros as otros")
       ->select("arranques.tarifa as tarifa")
       ->select("cf.sin_consumo as sin_consumo")
       ->join("medidores m", "arranques.id_medidor = m.id")
       ->join("apr_cargo_fijo cf", "m.id_diametro = cf.id_diametro and cf.tarifa=arranques.tarifa")
       ->where("arranques.id_socio", $id_socio)
       ->where("cf.id_apr", $id_apr)
       ->first();
    
    // print_r($datosCargoFijo);
    // exit();

      $datosCostoMetros          = $this->costo_metros
       ->select("costo_metros.id as id_costo_metros")
       ->select("costo_metros.desde")
       ->select("costo_metros.hasta")
       ->select("costo_metros.costo")
       ->join("apr_cargo_fijo cf", "costo_metros.id_cargo_fijo = cf.id")
       ->join("diametro d", "cf.id_diametro = d.id")
       ->where("cf.id_apr", $id_apr)
       ->where("cf.id_diametro", $datosCargoFijo["id_diametro"])
       ->where("cf.tarifa", $datosCargoFijo["tarifa"])
       ->where("costo_metros.estado", ACTIVO)
       ->findAll();

      $fecha_vencimiento2 = date_format(date_create($this->request->getPost("fecha_vencimiento")), 'm-Y');

     $datosConvenioDetalle = $this->convenio_detalle
     ->select("ifnull(sum(convenio_detalle.valor_cuota), 0) as total_servicios")
     ->join("convenios", "convenio_detalle.id_convenio=convenios.id")
     ->where("date_format(convenio_detalle.fecha_pago, '%m-%Y')", $fecha_vencimiento2)
     ->where("convenios.id_socio", $id_socio)
     ->where("convenios.estado", ACTIVO)
     ->first();

    $datosRepactacionesDetalle = $this->repactaciones_detalle
     ->select("ifnull(sum(repactaciones_detalle.valor_cuota), 0) as total_servicios")
     ->join("repactaciones", "repactaciones_detalle.id_repactacion=repactaciones.id")
     ->where("date_format(repactaciones_detalle.fecha_pago, '%m-%Y')", $fecha_vencimiento2)
     ->where("repactaciones.id_socio", $id_socio)
     ->where("repactaciones.estado", ACTIVO)
     ->first();

        // echo $fecha_vencimiento;
    // print_r($datosServicios);
    // exit();

    $tope_subsidio  = $datosApr["tope_subsidio"];
    $porcentaje     = $datosSubsidio ? substr($datosSubsidio["porcentaje"], 0, strlen($datosSubsidio["porcentaje"]) - 1) : 0;


      $cargo_fijo_sc=$datosCargoFijo["sin_consumo"];

      
      $sin_consumo=$lectura_actual-$lectura_anterior;

      if($sin_consumo<1 && $cargo_fijo_sc>0){
        $cargo_fijo     = $datosCargoFijo["sin_consumo"];
      }else{
        $cargo_fijo     = $datosCargoFijo["cargo_fijo"];
      }

      $cargo_fijoSub=$cargo_fijo;
      
      if($porcentaje>0 and $porcentaje!=""){
        $cargo_fijoSub=($cargo_fijo*$porcentaje) / 100;
      }
      // echo $sin_consumo;
      // echo $cargo_fijo;
      // exit();

      
      $alcantarillado = ($datosCargoFijo["alcantarillado"]*$porcentaje)/100;
      $cuota_socio    = $datosCargoFijo["cuota_socio"];
      $otros          = $datosCargoFijo["otros"];

      $total_servicios   = $datosConvenioDetalle != NULL ? intval($datosConvenioDetalle["total_servicios"]) : 0;
      $cuota_repactacion = $datosRepactacionesDetalle != NULL ? intval($datosRepactacionesDetalle["total_servicios"]) : 0;

      helper('calcular_montos');
      $montos = calcular_montos(
       $lectura_anterior,
       $lectura_actual,
       $tope_subsidio,
       $datosCostoMetros,
       $cargo_fijo,
       $porcentaje,
       $total_servicios,
       $cuota_repactacion,
       $alcantarillado,
       $cuota_socio,
       $otros
      );

      $monto_subsidio   = $montos["monto_subsidio"];
      $metros           = $montos["metros_consumidos"];
      $subtotal         = $montos["subtotal"];
      $monto_facturable = $montos["monto_facturable"];
      $total_mes        = $montos["total_mes"];

      $datosMetros = [
       "id_socio"          => $id_socio,
       "monto_subsidio"    => $monto_subsidio,
       "fecha_ingreso"     => date_format(date_create($mes_consumo), 'Y-m-d'),
       "fecha_vencimiento" => date_format(date_create($fecha_vencimiento), 'Y-m-d'),
       "consumo_anterior"  => $lectura_anterior,
       "consumo_actual"    => $lectura_actual,
       "metros"            => $metros,
       "subtotal"          => $subtotal,
       "total_servicios"   => $total_servicios,
       "cuota_repactacion" => $cuota_repactacion,
       "total_mes"         => $total_mes,
       "cargo_fijo"        => $cargo_fijoSub,
       "monto_facturable"  => $monto_facturable,
       "alcantarillado"    => $alcantarillado,
       "cuota_socio"       => $cuota_socio,
       "otros"             => $otros,
       "id_usuario"        => $id_usuario,
       "fecha"             => $fecha,
       "id_apr"            => $id_apr
      ];

      // print_r($datosMetros);

      if ($tipo_facturacion == T_MEDIO) {
        $datosMetros["tipo_facturacion"] = T_MEDIO;
      }

      if ($id_metros != 0) {
        $estado_traza      = MODIFICAR_METROS;
        $datosMetros["id"] = $id_metros;
      } else {
        $estado_traza = INGRESO_METROS;
      }

      $this->db->transStart();
      $this->metros->save($datosMetros);

      if ($id_metros == "") {
        $obtener_id = $this->metros->select("max(id) as id_metros")
                                   ->first();
        $id_metros  = $obtener_id["id_metros"];
      }

      $datosTraza = [
       "id_metros"  => $id_metros,
       "estado"     => $estado_traza,
       "id_usuario" => $id_usuario,
       "fecha"      => $fecha
      ];

      $this->metros_traza->save($datosTraza);
      $this->db->transComplete();

      if ($this->db->transStatus()) {
        $respuesta = [
         "estado"  => "OK",
         "mensaje" => "Lectura ingresada correctamente"
        ];

        return json_encode($respuesta);
      } else {
        $respuesta = [
         "estado"  => "Error",
         "mensaje" => "Error al ingresar la lectura, inténtelo nuevamente, si el problema persiste, comuníquese con soporte"
        ];

        return json_encode($respuesta);
      }
    } else {
      $errors    = implode(",", $this->validation->getErrors());
      $respuesta = [
       "estado"  => "Error",
       "mensaje" => $errors
      ];

      return json_encode($respuesta);
    }
  }

  public function obtener_promedio() {
    $this->validar_sesion();
    if ($this->request->getMethod() == "post" && $this->validate($this->validacion_id_socio)) {
      $id_socio    = $this->request->getPost("id_socio");
      $datosMetros = $this->metros->select("CAST(AVG(metros) as SIGNED) as promedio")
                                  ->where("id_socio", $id_socio)
                                  ->first();
      $respuesta   = [
       "estado"  => "OK",
       "mensaje" => $datosMetros["promedio"]
      ];

      return json_encode($respuesta);
    } else {
      $errors    = implode(",", $this->validation->getErrors());
      $respuesta = [
       "estado"  => "Error",
       "mensaje" => $errors
      ];

      return json_encode($respuesta);
    }
  }

  public function promedio3_meses($mes,$lectura,$id_socio,$lectura_anterior) {
    
    $this->validar_sesion();
    $db=$this->db;

    $consumo=$lectura-$lectura_anterior;
    // echo $consumo;

    $mes=explode('-',$mes);
    $mes=$mes[1].'-'.$mes[0].'-01';

    $consulta="SELECT CAST(AVG(metros) as SIGNED) as promedio
                FROM metros 
                WHERE id_socio = $id_socio 
                AND fecha_ingreso >= DATE_SUB('$mes', INTERVAL 3 MONTH) 
                AND fecha_ingreso < '$mes'";

    // echo $consulta;
    $query2 = $db->query($consulta);
    $result2  = $query2->getResultArray();
    $promedio=$result2[0]['promedio'];

    // echo $consumo;

    if($consumo<$promedio){
      $mensaje='<span style="color:red">El consumo actual '.$consumo.' m3 es menor al consumo promedio de los ultimos 3 meses ('.$promedio.' m3)</span>';
    }

    if($consumo>$promedio){
      $mensaje='<span style="color:orange">El consumo actual '.$consumo.' m3 es mayor al consumo promedio de los ultimos 3 meses ('.$promedio.' m3)';
    }

    if($consumo==$promedio){
      $mensaje='<span style="color:green">El consumo actual '.$consumo.' m3 es igual al consumo promedio de los ultimos 3 meses ('.$promedio.' m3)';
    } 
    
    if($consumo==0){
      $mensaje='<span style="color:red">El consumo actual fue 0';
    }
      $respuesta   = [
       "estado"  => "OK",
       "mensaje" => $mensaje
      ];

      return json_encode($respuesta);
   
  }




  public function importar_planilla(){
      $this->validar_sesion();
      $id_apr=$this->sesión->id_apr_ses;
      define("ACTIVO", 1);

      if ($this->request->getMethod() == "post") {
        $mes = $this->request->getPost("dt_mes_consumo");
        $Vencimiento = $this->request->getPost("dt_fecha_vencimiento");
        $file = $this->request->getFile("lecturas");

        $name_file = $file->getName();

     
        $extension = pathinfo($name_file);
        echo $extension['extension'];


       if($name_file!="" && $mes!="" && $Vencimiento!=""){
        if (!$file->isValid()) {
          throw new RuntimeException($file->getErrorString() . "(" . $file->getError() . ")");
        } else {

          if($extension['extension']=='xlsx'){
            $reader  = \PhpOffice\PhpSpreadsheet\IOFactory::createReader("Xlsx");
          }elseif($extension['extension']=='xls'){
            $reader  = \PhpOffice\PhpSpreadsheet\IOFactory::createReader("Xls");
          }else{
            echo 'Archivo no valido';
            exit();
          }
            $spreadsheet = $reader->load($file);
            $sheet       = $spreadsheet->getSheet(0);
                                                        
        $filas_total=0;   
        $filas_ok=0; 
        foreach ($sheet->getRowIterator(2) as $row) {
                $filas_total++;
                $medidor= trim($sheet->getCellByColumnAndRow(1, $row->getRowIndex()));
                $lectura=trim($sheet->getCellByColumnAndRow(8, $row->getRowIndex()));

                define("ACTIVO", 1);

          $datosSocios = $this->arranques
             ->select("s.id as id_socio")
             ->select("concat(s.rut, '-', s.dv) as rut")
             ->select("s.rol")
             ->select("concat(s.nombres, ' ', s.ape_pat, ' ', s.ape_mat) as nombre_socio")
             ->select("date_format(s.fecha_entrada, '%d-%m-%Y') as fecha_entrada")
             ->select("arranques.id as id_arranque")
             ->select("m.id_diametro")
             ->select("d.glosa as diametro")
             ->select("sec.nombre as sector")
             ->select("case when sub.estado = 1 then p.glosa else '0%' end as subsidio")
             ->select("case when  p.glosa = '50%' then ap.tope_subsidio50 else ap.tope_subsidio end as tope_subsidio")
             //->select("(select tope_subsidio from apr where id = s.id_apr) as tope_subsidio")
             ->select("ifnull((select consumo_actual from metros m where m.id = (select max(m2.id) from metros m2 where m2.id_socio = arranques.id_socio and estado <> 0)), 0) as consumo_anterior")
             ->select("cf.cargo_fijo")
             ->select("s.abono")
             ->select("ifnull(arranques.monto_alcantarillado, 0) as alcantarillado")
             ->select("ifnull(arranques.monto_cuota_socio, 0) as cuota_socio")
             ->select("ifnull(arranques.monto_otros, 0) as otros")
             ->select("arranques.id_tipo_documento")
             ->select("arranques.tarifa")
             ->select("m.numero as numero_med")
             ->select("cf.id as id_cargo_fijo")
             ->select("cf.sin_consumo as sin_consumo")
             ->join("medidores m", "arranques.id_medidor = m.id")
             ->join("diametro d", "m.id_diametro = d.id")
             ->join("socios s", "arranques.id_socio = s.id")
             ->join("sectores sec", "arranques.id_sector = sec.id")
             ->join("subsidios sub", "sub.id_socio = s.id", "left")
             ->join("porcentajes p", "sub.id_porcentaje = p.id", "left")
             ->join("apr_cargo_fijo cf", "cf.id_apr = s.id_apr and cf.id_diametro = m.id_diametro and cf.tarifa=arranques.tarifa")
             ->join("apr ap", "ap.id = s.id_apr")
             ->where("s.id_apr", $id_apr)
             ->where("m.id_apr", $id_apr)
             ->where("m.numero", $medidor)
             ->first();

                  $id_socio = $datosSocios['id_socio'];
                  $rut = $datosSocios['rut'];
                  $rol = $datosSocios['rol'];
                  $nombre_socio = $datosSocios['nombre_socio'];
                  $fecha_entrada = $datosSocios['fecha_entrada'];
                  $id_arranque = $datosSocios['id_arranque'];
                  $id_diametro = $datosSocios['id_diametro'];
                  $diametro = $datosSocios['diametro'];
                  $sector = $datosSocios['sector'];
                  $subsidio = $datosSocios['subsidio'];
                  $tope_subsidio = $datosSocios['tope_subsidio'];
                  $consumo_anterior = $datosSocios['consumo_anterior'];
                  $cargo_fijo = $datosSocios['cargo_fijo'];
                  $abono = $datosSocios['abono'];
                  $alcantarillado = $datosSocios['alcantarillado'];
                  $cuota_socio = $datosSocios['cuota_socio'];
                  $otros = $datosSocios['otros'];
                  $id_tipo_documento = $datosSocios['id_tipo_documento'];
                  $numero_med = $datosSocios['numero_med'];
                  $id_cargo_fijo = $datosSocios['id_cargo_fijo'];
                  $tarifa = $datosSocios['tarifa'];
                  $cargo_fijo_sc = $datosSocios['sin_consumo'];

                  $subsidio = explode("%",$subsidio);
                  $subsidio = intval($subsidio[0]);
                  $monto_subsidio=0;
             
                  // echo $cargo_fijo_sc;exit();
                  $existe_consumo_mes = $this->metros->select("count(*) as filas")
                                       ->where("id_socio", $id_socio)
                                       ->where("date_format(fecha_ingreso, '%m-%Y')", $mes)
                                       ->where("estado", 1)
                                       ->first();
                  $filasexiste = $existe_consumo_mes["filas"];

                if($lectura>=$consumo_anterior && $id_socio!="" && $filasexiste==0){

                    $metros_consumidos=$lectura-$consumo_anterior;

                    $datosCostoMetros = json_decode($this->costo_metros->datatable_costo_metros_consumo($this->db, $this->sesión->id_apr_ses, $id_diametro, 0,$tarifa));

                    
                    // print_r($datosCostoMetros);
                    // exit();
                    $subtotal=0;
                    $base=0;
                    $total_subsidio=0;

                        for ($i = 0; $i <= $metros_consumidos; $i ++) {

                        foreach ($datosCostoMetros as $key => $value) {
                          foreach ($value as $k => $v) {
                            
                            if ($i >= intval($v->desde) and $i <= intval($v->hasta)) {
                              
                              if (intval($v->id_costo_metros) == 0 and $subtotal==0) {
                                $subtotal = intval($v->costo);
                                $base     = intval($v->costo);
                              } else if(intval($v->id_costo_metros) != 0){
                                $subtotal = $subtotal + intval($v->costo);
                              }

                              if ($i <= intval($tope_subsidio)) {
                                $total_subsidio = $subtotal-$base;
                              }

                              if($subsidio>0){
                                $cargo_fijoSub=$base*$subsidio/100;
                              }else{
                                $cargo_fijoSub=0;
                              }
                            }
                          }


                        }
                      }
                      
                      if($metros_consumidos==0 && $cargo_fijo_sc>0){
                        $cargo_fijo=$cargo_fijo_sc;
                        $subtotal= $cargo_fijo_sc * $subsidio / 100;
                      }else{
                        $subtotal= $subtotal - $cargo_fijoSub;
                      }

                     

                      if($subsidio>0){
                         $monto_subsidio = $total_subsidio * $subsidio / 100;
                         $alcantarillado= $alcantarillado * $subsidio / 100;
                      }

                      $fecha_vencimiento = date_format(date_create($this->request->getPost("dt_fecha_vencimiento")), 'm-Y');

                      $datosConvenioDetalle = $this->convenio_detalle
                     ->select("ifnull(sum(convenio_detalle.valor_cuota), 0) as total_servicios")
                     ->join("convenios", "convenio_detalle.id_convenio=convenios.id")
                     ->where("date_format(convenio_detalle.fecha_pago, '%m-%Y')", $fecha_vencimiento)
                     ->where("convenios.id_socio", $id_socio)
                     ->where("convenios.estado", ACTIVO)
                     ->first();

                    if ($datosConvenioDetalle != NULL) {
                      $total_servicios = intval($datosConvenioDetalle["total_servicios"]);
                    } else {
                      $total_servicios = 0;
                    }

                    $datosRepactacionesDetalle = $this->repactaciones_detalle
                     ->select("ifnull(sum(repactaciones_detalle.valor_cuota), 0) as total_servicios")
                     ->join("repactaciones", "repactaciones_detalle.id_repactacion=repactaciones.id")
                     ->where("date_format(repactaciones_detalle.fecha_pago, '%m-%Y')", $fecha_vencimiento)
                     ->where("repactaciones.id_socio", $id_socio)
                     ->where("repactaciones.estado", ACTIVO)
                     ->first();

                    if ($datosRepactacionesDetalle != NULL) {
                      $cuota_repactacion = intval($datosRepactacionesDetalle["total_servicios"]);
                    } else {
                      $cuota_repactacion = 0;
                    }

                    $datosServicios = [
                     "total_servicios"   => $total_servicios,
                     "cuota_repactacion" => $cuota_repactacion
                    ];

                    $monto_facturable=$subtotal-$monto_subsidio;
                    $total_mes=$monto_facturable+$total_servicios+$cuota_repactacion+$alcantarillado+$cuota_socio+$otros;

                    $fecha      = date("Y-m-d H:i:s");
                    $id_usuario = $this->sesión->id_usuario_ses;

                    $datosMetros = [
                   "id_socio"          => $id_socio,
                   "monto_subsidio"    => $monto_subsidio,
                   "fecha_ingreso"     => date_format(date_create('01-'.$mes), 'Y-m-d'),
                   "fecha_vencimiento" => date_format(date_create($Vencimiento), 'Y-m-d'),
                   "consumo_anterior"  => $consumo_anterior,
                   "consumo_actual"    => $lectura,
                   "metros"            => $metros_consumidos,
                   "subtotal"          => $subtotal,
                   "multa"             => 0,
                   "total_servicios"   => $total_servicios,
                   "cuota_repactacion" => $cuota_repactacion,
                   "total_mes"         => $total_mes,
                   "cargo_fijo"        => $cargo_fijo,
                   "monto_facturable"  => $monto_facturable,
                   "id_usuario"        => $id_usuario,
                   "fecha"             => $fecha,
                   "id_apr"            => $id_apr,
                   "alcantarillado"    => $alcantarillado,
                   "cuota_socio"       => $cuota_socio,
                   "otros"             => $otros
                  ];

                  // print_r($datosMetros);
                  // exit();

                  if($this->metros->save($datosMetros)){
                      $filas_ok++;

                      $obtener_id = $this->metros->select("max(id) as id_metros")
                                                 ->first();
                      $id_metros  = $obtener_id["id_metros"];                    

                      $datosTraza = [
                       "id_metros"   => $id_metros,
                       "estado"      => 1,
                       "observacion" => 'CARGA MASIVA',
                       "id_usuario"  => $id_usuario,
                       "fecha"       => $fecha
                      ];

                      $this->metros_traza->save($datosTraza);
                  }
                }
              }

        } 


       }else{
        echo "Debe llenar todos los datos";
       }
    }

    echo 'Se ingresaron '.$filas_ok.' de un total de '.$filas_total;
  }

  function tomaLectura(){

        $objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $objPHPExcel->setActiveSheetIndex(0);

        $objPHPExcel->getActiveSheet()->setCellValue('A1', 'N° Medidor');
        $objPHPExcel->getActiveSheet()->setCellValue('B1', 'Id socio');
        $objPHPExcel->getActiveSheet()->setCellValue('C1', 'Rol');
        $objPHPExcel->getActiveSheet()->setCellValue('D1', 'Socio');
        $objPHPExcel->getActiveSheet()->setCellValue('E1', 'Sector');
        $objPHPExcel->getActiveSheet()->setCellValue('F1', 'Arranque');
        $objPHPExcel->getActiveSheet()->setCellValue('G1', 'Lectura Anterior');
        $objPHPExcel->getActiveSheet()->setCellValue('H1', 'Lectura Actual');

       $sheet = $objPHPExcel->getActiveSheet();

       foreach ($sheet->getColumnIterator() as $column) {
         $sheet->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
      }

      $this->validar_sesion();
      $id_apr=$this->sesión->id_apr_ses;

      // $header = [array("Customer Number", "Customer Name", "Address", "City", "State", "Zip")];
       $datosSocios = $this->arranques
             ->select("m.numero as numero_med")
             ->select("s.id as id_socio")
             ->select("s.rol")
             ->select("concat(s.nombres, ' ', s.ape_pat, ' ', s.ape_mat) as nombre_socio")
             ->select("sec.nombre as sector")
             ->select("arranques.id as id_arranque") 
             ->select("ifnull((select consumo_actual from metros m where m.id = (select max(m2.id) from metros m2 where m2.id_socio = arranques.id_socio and estado <> 0)), 0) as consumo_anterior")
             ->join("medidores m", "arranques.id_medidor = m.id")
             ->join("diametro d", "m.id_diametro = d.id")
             ->join("socios s", "arranques.id_socio = s.id")
             ->join("sectores sec", "arranques.id_sector = sec.id")
             ->join("subsidios sub", "sub.id_socio = s.id", "left")
             ->join("porcentajes p", "sub.id_porcentaje = p.id", "left")
             ->where("s.id_apr", $id_apr)
             ->where("m.id_apr", $id_apr)
             ->orderBy("sec.nombre")
             ->findAll();

      $sheet->fromArray($datosSocios, NULL, 'A2'); 

      header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); 
      header('Content-Disposition: attachment;filename="Toma_lectura.xlsx"'); 

      $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($objPHPExcel, 'Xlsx');
      $writer->save('php://output');

  }


  /**
   * Endpoint receptor de archivos masivos de lectura por Script / API
   * Recibe: 'id_apr' (POST) y 'lecturas' (FILE - Excel)
   */
  public function cargar_lecturas_api()
  {
    // 1. Validar parámetros requeridos vía POST
    $id_apr = $this->request->getPost("id_apr");
    $file   = $this->request->getFile("lecturas");

    if (!$id_apr || !$file || !$file->isValid()) {
      return $this->response->setStatusCode(400)->setJSON([
        "estado"  => "Error",
        "mensaje" => "Parámetros insuficientes: Se requiere 'id_apr' y un archivo Excel 'lecturas' válido."
      ]);
    }

    $nombre_archivo = $file->getName();

    // 2. Extraer Mes y Año desde el nombre del archivo (ej: LECTURAS_08_2026.xlsx)
    if (!preg_match('/(\d{2})_(\d{4})/', $nombre_archivo, $matches)) {
      return $this->response->setStatusCode(400)->setJSON([
        "estado"  => "Error",
        "mensaje" => "El nombre del archivo debe tener la estructura 'LECTURAS_MM_YYYY.xlsx' (ej: LECTURAS_08_2026.xlsx)"
      ]);
    }

    $mes = $matches[1];
    $anio = $matches[2];
    $mes_consumo = $mes . '-' . $anio; // Formato 08-2026

    // Calcular Fecha de Vencimiento (+30 días)
    $fecha_base = new \DateTime("$anio-$mes-30");
    $fecha_base->modify('+30 days');
    $fecha_vencimiento_sql = $fecha_base->format('Y-m-d');
    $fecha_vencimiento_fmt = $fecha_base->format('d-m-Y');

    // 3. Validar estado de carga previa en base de datos
    $md_archivos = new Md_lecturas_archivos();
    $yaProcesado = $md_archivos->where("id_apr", $id_apr)
      ->where("nombre_archivo", $nombre_archivo)
      ->first();

    if ($yaProcesado && $yaProcesado['filas_procesadas'] >= $yaProcesado['filas_totales'] && $yaProcesado['filas_totales'] > 0) {
      return $this->response->setStatusCode(409)->setJSON([
        "estado"  => "Error",
        "mensaje" => "El archivo '{$nombre_archivo}' ya fue procesado completamente para el APR {$id_apr} el {$yaProcesado['fecha_proceso']}."
      ]);
    }

    // 4. Procesar el archivo Excel
    $extension = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));

    if ($extension == 'xlsx') {
      $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader("Xlsx");
    } elseif ($extension == 'xls') {
      $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader("Xls");
    } else {
      return $this->response->setStatusCode(400)->setJSON([
        "estado"  => "Error",
        "mensaje" => "Formato no válido. Solo se admiten archivos .xlsx o .xls"
      ]);
    }

    define("ACTIVO", 1);
    $spreadsheet = $reader->load($file->getTempName());
    $sheet       = $spreadsheet->getSheet(0);

    $filas_total     = 0;
    $filas_ok        = 0;
    $errores_detalle = [];

    foreach ($sheet->getRowIterator(2) as $row) {
      $num_fila = $row->getRowIndex();
      $filas_total++;

      $medidor = trim($sheet->getCellByColumnAndRow(1, $num_fila));
      $lectura = trim($sheet->getCellByColumnAndRow(8, $num_fila));

      if (empty($medidor) || $lectura === '') {
        $errores_detalle[] = [
          "fila"    => $num_fila,
          "medidor" => $medidor ?: 'N/A',
          "motivo"  => "Medidor o lectura vacía"
        ];
        continue;
      }

      $datosSocios = $this->arranques
        ->select("s.id as id_socio")
        ->select("m.id_diametro")
        ->select("sec.nombre as sector")
        ->select("case when sub.estado = 1 then p.glosa else '0%' end as subsidio")
        ->select("case when p.glosa = '50%' then ap.tope_subsidio50 else ap.tope_subsidio end as tope_subsidio")
        ->select("ifnull((select consumo_actual from metros m where m.id = (select max(m2.id) from metros m2 where m2.id_socio = arranques.id_socio and estado <> 0)), 0) as consumo_anterior")
        ->select("cf.cargo_fijo")
        ->select("ifnull(arranques.monto_alcantarillado, 0) as alcantarillado")
        ->select("ifnull(arranques.monto_cuota_socio, 0) as cuota_socio")
        ->select("ifnull(arranques.monto_otros, 0) as otros")
        ->select("arranques.tarifa")
        ->select("cf.sin_consumo as sin_consumo")
        ->join("medidores m", "arranques.id_medidor = m.id")
        ->join("socios s", "arranques.id_socio = s.id")
        ->join("sectores sec", "arranques.id_sector = sec.id")
        ->join("subsidios sub", "sub.id_socio = s.id", "left")
        ->join("porcentajes p", "sub.id_porcentaje = p.id", "left")
        ->join("apr_cargo_fijo cf", "cf.id_apr = s.id_apr and cf.id_diametro = m.id_diametro and cf.tarifa=arranques.tarifa")
        ->join("apr ap", "ap.id = s.id_apr")
        ->where("s.id_apr", $id_apr)
        ->where("m.id_apr", $id_apr)
        ->where("m.numero", $medidor)
        ->first();

      if (!$datosSocios) {
        $errores_detalle[] = [
          "fila"    => $num_fila,
          "medidor" => $medidor,
          "motivo"  => "Medidor no encontrado en el sistema para este APR"
        ];
        continue;
      }

      $id_socio         = $datosSocios['id_socio'];
      $id_diametro      = $datosSocios['id_diametro'];
      $tope_subsidio    = $datosSocios['tope_subsidio'];
      $consumo_anterior = $datosSocios['consumo_anterior'];
      $cargo_fijo       = $datosSocios['cargo_fijo'];
      $alcantarillado   = $datosSocios['alcantarillado'];
      $cuota_socio      = $datosSocios['cuota_socio'];
      $otros            = $datosSocios['otros'];
      $tarifa           = $datosSocios['tarifa'];
      $cargo_fijo_sc    = $datosSocios['sin_consumo'];

      $subsidio_arr     = explode("%", $datosSocios['subsidio']);
      $subsidio         = intval($subsidio_arr[0]);
      $monto_subsidio   = 0;

      // Valida si ya tiene lectura cargada este mes
      $existe_consumo_mes = $this->metros->select("count(*) as filas")
        ->where("id_socio", $id_socio)
        ->where("date_format(fecha_ingreso, '%m-%Y')", $mes_consumo)
        ->where("estado", 1)
        ->first();

      if ($existe_consumo_mes["filas"] > 0) {
        $errores_detalle[] = [
          "fila"     => $num_fila,
          "medidor"  => $medidor,
          "id_socio" => $id_socio,
          "motivo"   => "El socio ya tiene una lectura registrada para el mes {$mes_consumo}"
        ];
        continue;
      }

      if ($lectura < $consumo_anterior) {
        $errores_detalle[] = [
          "fila"             => $num_fila,
          "medidor"          => $medidor,
          "id_socio"         => $id_socio,
          "motivo"           => "La lectura actual ({$lectura}) es menor que la lectura anterior ({$consumo_anterior})"
        ];
        continue;
      }

      // Procesar e Insertar Consumo
      $metros_consumidos = $lectura - $consumo_anterior;
      $datosCostoMetros = json_decode($this->costo_metros->datatable_costo_metros_consumo($this->db, $id_apr, $id_diametro, 0, $tarifa));

      $subtotal = 0;
      $base = 0;
      $total_subsidio = 0;

      for ($i = 0; $i <= $metros_consumidos; $i++) {
        foreach ($datosCostoMetros as $value) {
          foreach ($value as $v) {
            if ($i >= intval($v->desde) && $i <= intval($v->hasta)) {
              if (intval($v->id_costo_metros) == 0 && $subtotal == 0) {
                $subtotal = intval($v->costo);
                $base     = intval($v->costo);
              } else if (intval($v->id_costo_metros) != 0) {
                $subtotal += intval($v->costo);
              }

              if ($i <= intval($tope_subsidio)) {
                $total_subsidio = $subtotal - $base;
              }

              $cargo_fijoSub = ($subsidio > 0) ? ($base * $subsidio / 100) : 0;
            }
          }
        }
      }

      if ($metros_consumidos == 0 && $cargo_fijo_sc > 0) {
        $cargo_fijo = $cargo_fijo_sc;
        $subtotal = $cargo_fijo_sc * $subsidio / 100;
      } else {
        $subtotal -= $cargo_fijoSub;
      }

      if ($subsidio > 0) {
        $monto_subsidio = $total_subsidio * $subsidio / 100;
        $alcantarillado = $alcantarillado * $subsidio / 100;
      }

      $datosConvenioDetalle = $this->convenio_detalle
        ->select("ifnull(sum(convenio_detalle.valor_cuota), 0) as total_servicios")
        ->join("convenios", "convenio_detalle.id_convenio=convenios.id")
        ->where("date_format(convenio_detalle.fecha_pago, '%m-%Y')", $mes_consumo)
        ->where("convenios.id_socio", $id_socio)
        ->where("convenios.estado", ACTIVO)
        ->first();

      $total_servicios = $datosConvenioDetalle ? intval($datosConvenioDetalle["total_servicios"]) : 0;

      $datosRepactacionesDetalle = $this->repactaciones_detalle
        ->select("ifnull(sum(repactaciones_detalle.valor_cuota), 0) as total_servicios")
        ->join("repactaciones", "repactaciones_detalle.id_repactacion=repactaciones.id")
        ->where("date_format(repactaciones_detalle.fecha_pago, '%m-%Y')", $mes_consumo)
        ->where("repactaciones.id_socio", $id_socio)
        ->where("repactaciones.estado", ACTIVO)
        ->first();

      $cuota_repactacion = $datosRepactacionesDetalle ? intval($datosRepactacionesDetalle["total_servicios"]) : 0;

      $monto_facturable = $subtotal - $monto_subsidio;
      $total_mes = $monto_facturable + $total_servicios + $cuota_repactacion + $alcantarillado + $cuota_socio + $otros;

      $fecha = date("Y-m-d H:i:s");

      $datosMetros = [
        "id_socio"          => $id_socio,
        "monto_subsidio"    => $monto_subsidio,
        "fecha_ingreso"     => date_format(date_create('01-' . $mes_consumo), 'Y-m-d'),
        "fecha_vencimiento" => $fecha_vencimiento_sql,
        "consumo_anterior"  => $consumo_anterior,
        "consumo_actual"    => $lectura,
        "metros"            => $metros_consumidos,
        "subtotal"          => $subtotal,
        "multa"             => 0,
        "total_servicios"   => $total_servicios,
        "cuota_repactacion" => $cuota_repactacion,
        "total_mes"         => $total_mes,
        "cargo_fijo"        => $cargo_fijo,
        "monto_facturable"  => $monto_facturable,
        "id_usuario"        => 1,
        "fecha"             => $fecha,
        "id_apr"            => $id_apr,
        "alcantarillado"    => $alcantarillado,
        "cuota_socio"       => $cuota_socio,
        "otros"             => $otros
      ];

      if ($this->metros->save($datosMetros)) {
        $filas_ok++;
        $obtener_id = $this->metros->select("max(id) as id_metros")->first();

        $datosTraza = [
          "id_metros"   => $obtener_id["id_metros"],
          "estado"      => 1,
          "observacion" => 'CARGA AUTOMATICA SCRIPT (' . $nombre_archivo . ')',
          "id_usuario"  => 0,
          "fecha"       => $fecha
        ];
        $this->metros_traza->save($datosTraza);
      }
    }

    // 5. Registrar / Actualizar en historial
    if ($yaProcesado) {
      $total_acumulado = $yaProcesado['filas_procesadas'] + $filas_ok;
      $md_archivos->update($yaProcesado['id'], [
        "filas_procesadas" => $total_acumulado,
        "filas_totales"    => $filas_total,
        "fecha_proceso"     => date("Y-m-d H:i:s")
      ]);
      $mensaje_salida = "Se procesaron {$filas_ok} lecturas nuevas (Total acumulado: {$total_acumulado} de {$filas_total}).";
    } else {
      $md_archivos->insert([
        "id_apr"            => $id_apr,
        "nombre_archivo"    => $nombre_archivo,
        "mes_consumo"       => $mes_consumo,
        "fecha_vencimiento" => $fecha_vencimiento_sql,
        "filas_procesadas"  => $filas_ok,
        "filas_totales"     => $filas_total,
        "fecha_proceso"     => date("Y-m-d H:i:s")
      ]);
      $mensaje_salida = "Se procesaron {$filas_ok} de {$filas_total} lecturas correctamente.";
    }

    return $this->response->setJSON([
      "estado"            => "OK",
      "mensaje"           => $mensaje_salida,
      "archivo"           => $nombre_archivo,
      "fecha_vencimiento" => $fecha_vencimiento_fmt,
      "registros_omitidos" => count($errores_detalle),
      "errores_detalle"   => $errores_detalle
    ]);
  }
}

?>