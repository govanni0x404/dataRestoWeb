<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * 04-12-2026: la intranet validó al usuario, pero la base de datos de la empresa no se puede usar.
 * La muestra Login::errorIngreso() en vez de la página "No se pudo completar la operación" de CI3.
 * Sin datos del servidor (igual que error_db.php en producción): el detalle queda en el log con la referencia.
 *
 * Variables: $titulo, $queHacer, $reintentar (bool), $empresa, $referencia, $motivo, $hora, $cambioEmpresa (bool)
 */
$h = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
$asunto = rawurlencode('DataRestoWeb: no se puede entrar a la empresa (ref. ' . $referencia . ')');
$cuerpo = rawurlencode("Referencia: $referencia\nFecha: $hora\nMotivo: $motivo\nEmpresa: $empresa\n");
?><!DOCTYPE html>
<html lang="es-CL" translate="no">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>No se pudo entrar · DataRestoWeb</title>
    <link rel="icon" type="image/png" href="<?php echo base_url() ?>assets/dist/img/ico/datamaule36x36.png?v=2"><!-- v1.71.1: tipo PNG real y ?v=2 para que el navegador lo vuelva a pedir -->
    <link href="<?php echo base_url() ?>assets/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css" />
    <style type="text/css">
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', 'Poppins', -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
            background: #2d3748 url("<?php echo base_url() ?>assets/dist/img/imgfondoo.jpg") no-repeat center center fixed;
            background-size: cover;
            min-height: 100vh; min-height: 100dvh;
            display: flex; align-items: center; justify-content: center;
            padding: 20px; position: relative; color: #2d3748;
        }
        body::before { content: ''; position: fixed; inset: 0; background: rgba(0, 0, 0, .45); z-index: 0; }
        .ei-card {
            position: relative; z-index: 1; width: 100%; max-width: 520px;
            background: rgba(255, 255, 255, .97); border-radius: 24px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, .35); padding: 34px 32px 28px;
        }
        .ei-logo { display: block; width: 96px; height: auto; margin: 0 auto 16px; }
        .ei-icono {
            width: 64px; height: 64px; border-radius: 50%; margin: 0 auto 16px;
            background: #fdecee; color: #e0344d; display: flex; align-items: center; justify-content: center; font-size: 28px;
        }
        h1 { font-size: 21px; font-weight: 700; text-align: center; margin-bottom: 6px; color: #1a202c; }
        .ei-empresa { text-align: center; color: #718096; font-size: 14px; margin-bottom: 20px; }
        .ei-motivo {
            background: #fff5f5; border: 1px solid #fed7d7; border-left: 4px solid #e0344d; border-radius: 12px;
            padding: 14px 16px; font-size: 15px; font-weight: 600; color: #9b2c2c; margin-bottom: 14px; line-height: 1.45;
        }
        .ei-ok { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; color: #2f6b1f; margin-bottom: 12px; line-height: 1.45; }
        .ei-ok i { margin-top: 2px; }
        .ei-texto { font-size: 14px; color: #4a5568; line-height: 1.55; margin-bottom: 18px; }
        .ei-ref {
            background: #f7fafc; border: 1px dashed #cbd5e0; border-radius: 12px; padding: 12px 14px;
            font-size: 13px; color: #4a5568; margin-bottom: 22px; display: grid; grid-template-columns: auto 1fr; gap: 4px 12px;
        }
        .ei-ref b { color: #2d3748; font-weight: 600; }
        .ei-ref code { font-family: Consolas, Monaco, monospace; font-size: 14px; font-weight: 700; color: #1a202c; letter-spacing: .5px; }
        .ei-botones { display: flex; flex-direction: column; gap: 10px; }
        .ei-btn {
            display: flex; align-items: center; justify-content: center; gap: 8px; height: 50px; border-radius: 12px;
            font-size: 15px; font-weight: 600; text-decoration: none; transition: transform .15s ease, box-shadow .15s ease;
        }
        .ei-btn:hover { transform: translateY(-1px); text-decoration: none; }
        .ei-btn-primario { background: #568c30; color: #fff; box-shadow: 0 8px 20px rgba(86, 140, 48, .35); }
        .ei-btn-primario:hover { color: #fff; }
        .ei-btn-secundario { background: #fff; color: #2d3748; border: 1px solid #cbd5e0; }
        .ei-btn-secundario:hover { color: #1a202c; }
        @media (max-width: 480px) { .ei-card { padding: 26px 20px 22px; } h1 { font-size: 19px; } }
    </style>
</head>
<body>
    <main class="ei-card" role="main">
        <img class="ei-logo" src="<?php echo base_url() ?>assets/dist/img/logo_datamaule_d.png" alt="Datamaule">
        <div class="ei-icono" aria-hidden="true"><i class="fa fa-database"></i></div>
        <h1><?php echo $cambioEmpresa ? 'No se pudo cambiar de empresa' : 'No se pudo entrar a tu empresa'; ?></h1>
        <?php if ($empresa !== ''): ?>
            <p class="ei-empresa"><?php echo $h($empresa); ?></p>
        <?php endif; ?>

        <div class="ei-motivo" role="alert"><?php echo $h($titulo); ?></div>

        <p class="ei-ok"><i class="fa fa-check-circle"></i>
            <span>Tu usuario y tu contraseña están bien: la intranet los validó.<?php if ($cambioEmpresa): ?> Sigues trabajando en la empresa anterior.<?php endif; ?></span>
        </p>
        <p class="ei-texto"><?php echo $h($queHacer); ?></p>

        <div class="ei-ref">
            <b>Referencia</b><code><?php echo $h($referencia); ?></code>
            <b>Fecha</b><span><?php echo $h($hora); ?></span>
            <b>Motivo</b><span><?php echo $h($motivo); ?></span>
        </div>

        <div class="ei-botones">
            <?php if ($cambioEmpresa): ?>
                <a class="ei-btn ei-btn-primario" href="<?php echo base_url() ?>"><i class="fa fa-arrow-left"></i> Volver a la empresa anterior</a>
            <?php else: ?>
                <a class="ei-btn <?php echo $reintentar ? 'ei-btn-primario' : 'ei-btn-secundario'; ?>" href="<?php echo base_url() ?>"><i class="fa fa-refresh"></i> Volver a intentar</a>
            <?php endif; ?>
            <a class="ei-btn <?php echo ($reintentar || $cambioEmpresa) ? 'ei-btn-secundario' : 'ei-btn-primario'; ?>"
               href="mailto:datamaule@gmail.com?subject=<?php echo $asunto; ?>&amp;body=<?php echo $cuerpo; ?>"><i class="fa fa-envelope-o"></i> Avisar a Datamaule</a>
        </div>
    </main>
</body>
</html>
