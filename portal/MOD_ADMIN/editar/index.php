<?php
require_once __DIR__ . '/../../../core/bootstrap.php';
require_once("../../sesion.php");

requerir_rol('ADMIN');
include("../../base_pit/conect_pit.php");
include("../../includes_pit/sidebar_admin.php"); 


/*=========================================
BUSCADOR
=========================================*/

$busqueda = "";

if(isset($_GET['buscar']))
{
    $busqueda = trim($_GET['buscar']);
}

$sql = "
SELECT DISTINCT

u.id_usuario,
u.usuario,
u.activo,

GROUP_CONCAT(
    t.nombre
    SEPARATOR ', '
) AS roles

FROM usuarios u

LEFT JOIN usuario_tipo ut
    ON u.id_usuario = ut.id_usuario

LEFT JOIN tipos t
    ON ut.id_tipo = t.id_tipo

LEFT JOIN personal_academico pa
    ON u.id_usuario = pa.id_usuario

LEFT JOIN directivos d
    ON u.id_usuario = d.id_usuario

LEFT JOIN administradores_psicologos ap
    ON u.id_usuario = ap.id_usuario

LEFT JOIN tutorados tu
    ON u.id_usuario = tu.id_usuario

WHERE

u.usuario LIKE ?

OR pa.nombre LIKE ?
OR pa.apellido_p LIKE ?
OR pa.apellido_m LIKE ?
OR pa.no_empleado LIKE ?

OR d.nombre LIKE ?
OR d.apellido_p LIKE ?
OR d.apellido_m LIKE ?
OR d.no_empleado LIKE ?

OR ap.nombre LIKE ?
OR ap.apellido_p LIKE ?
OR ap.apellido_m LIKE ?
OR ap.no_empleado LIKE ?

OR tu.nombre LIKE ?
OR tu.apellido_p LIKE ?
OR tu.apellido_m LIKE ?
OR tu.matricula LIKE ?

GROUP BY u.id_usuario

ORDER BY u.usuario
";

$stmt = $conn->prepare($sql);

$valor = "%".$busqueda."%";

$stmt->bind_param(
    "sssssssssssssssss",
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor,
    $valor
);

$stmt->execute();

$resultado = $stmt->get_result();

?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="stylesheet" href="css/estilo.css">
<div class="separador"></div>
<div class="separador"></div>

<div class="contenedor-editar">

    <div class="titulo-principal">

        <h1>EDITAR USUARIOS</h1>

<?php
/* Cuentas antiguas docente + tutor que conviene separar */
$__combinadas = [];
try {
    $__combinadas = sist_db_filas($conn,
        "SELECT u.id_usuario, " . sist_sql_nombre('pa') . " AS nombre
         FROM usuarios u JOIN personal_academico pa ON pa.id_usuario = u.id_usuario
         JOIN usuario_tipo ut ON ut.id_usuario = u.id_usuario JOIN tipos t ON t.id_tipo = ut.id_tipo
         GROUP BY u.id_usuario HAVING SUM(t.nombre = 'DOCENTE') > 0 AND SUM(t.nombre = 'TUTOR') > 0
         ORDER BY nombre");
} catch (Throwable $e) {
}
if ($__combinadas): ?>
        <div style="background:#fff7e0;border-left:5px solid #f59e0b;border-radius:10px;padding:12px 16px;margin:12px 0;color:#7a4b00;text-align:left">
            <b><?= count($__combinadas) ?> cuenta(s) antiguas son docente y tutor a la vez.</b>
            Ahora el tutor tiene su propia cuenta; sepáralas con un clic:
            <?php foreach ($__combinadas as $__c): ?>
                <a href="separar_tutor.php?id=<?= (int) $__c['id_usuario'] ?>" style="display:inline-block;margin:4px 6px 0 0;padding:3px 10px;border-radius:999px;background:#fff;border:1px solid #f59e0b;color:#7a4b00;text-decoration:none"><?= e($__c['nombre']) ?></a>
            <?php endforeach; ?>
        </div>
<?php endif; ?>

        <p>
            Busque un usuario para visualizar
            o modificar su información.
        </p>

    </div>

    <!-- BUSCADOR -->

    <div class="card-busqueda">

        <form method="GET">

            <input
                type="text"
                name="buscar"
                placeholder="Buscar por usuario, nombre, matrícula o no. empleado..."
                value="<?php echo htmlspecialchars($busqueda); ?>"
            >

            <button type="submit">
                Buscar
            </button>
            <?php if(isset($_GET['ok'])){ ?>
            <div class="alerta-exito">
                 ✓ Usuario actualizado correctamente.
            </div>
            <?php } ?>
            
            <?php if(isset($_GET['error'])){ ?>
            <div class="mensaje-error">
            ✗ Ocurrió un error al actualizar.
            </div>
            <?php } ?>
            <?php if(isset($_GET['correo'])){ ?>
            <div class="mensaje-error">
            ✗ <?php echo ($_GET['correo'] ?? '') === '2' ? 'El correo electrónico es obligatorio.' : 'El correo electrónico no es válido.'; ?>
            </div>
            <?php } ?>
            <?php if(isset($_GET['password'])){ ?>
            <div class="mensaje-error">
            ✗ La contraseña debe tener al menos 8 caracteres e incluir letras y números.
            </div>
<?php } ?>
        </form>

    </div>

    <!-- RESULTADOS -->
    <div class="contenedor-cards">

<?php

if($resultado->num_rows > 0)
{

    while($fila = $resultado->fetch_assoc())
    {

        $estadoClase =
        ($fila['activo'] == 1)
        ? "estado-activo"
        : "estado-inactivo";

        $estadoTexto =
        ($fila['activo'] == 1)
        ? "ACTIVO"
        : "INACTIVO";

        ?>

        <div class="card-usuario fadeIn">

            <div class="icono-usuario">
                👤
            </div>

            <div class="nombre-usuario">
                <?php echo $fila['usuario']; ?>
            </div>

            <div class="roles-usuario">
                <?php echo $fila['roles']; ?>
            </div>

            <div class="<?php echo $estadoClase; ?>">
                <?php echo $estadoTexto; ?>
            </div>

            <a
                href="editar_usuario.php?id=<?php echo $fila['id_usuario']; ?>"
                class="btn-editar"
            >
                ✏ Editar Usuario
            </a>

        </div>

        <?php

    }

}
else
{
    ?>

    <div class="sin-resultados">

        <h3>
            No se encontraron usuarios.
        </h3>

        <p>
            Intente realizar otra búsqueda.
        </p>

    </div>

    <?php
}

?>

</div>
    

    

</div>

<script src="js/animaciones.js"></script>

<?php include("../../../includes/footer.php"); ?>