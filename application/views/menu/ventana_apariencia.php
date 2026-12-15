<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Ventana Apariencia (tema claro, oscuro o el del dispositivo).
   Se incluye desde views/menuTop.php (include: comparte sus variables). */ ?>
<?php // v1.70.5 (pedido del usuario): apariencia en una ventana con una muestra de cada tema; se aplica al tocarla ?>
<div class="modal fade ce-modal" id="modalApariencia" tabindex="-1" role="dialog" aria-labelledby="apTitulo">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="ce-cab">
                <div class="ce-cab-icono" aria-hidden="true"><i class="fa fa-adjust"></i></div>
                <div>
                    <h4 id="apTitulo">Apariencia</h4>
                    <p>Cómo se ve el sistema en este navegador</p>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="ce-cuerpo">
                <?php // La lista sigue existiendo (oculta): guarda el tema elegido y avisa a los gráficos (js.php) con su "change" ?>
                <select id="restoApariencia" hidden aria-hidden="true" tabindex="-1">
                    <option value="system">Tema del dispositivo</option>
                    <option value="light">Modo claro</option>
                    <option value="dark">Modo oscuro</option>
                </select>
                <div class="ce-temas" role="radiogroup" aria-label="Tema">
                    <button type="button" class="ce-tema" role="radio" aria-checked="false" data-tema="light"><span class="ce-muestra claro" aria-hidden="true"><span><i></i><i></i></span></span><div><b><i class="fa fa-sun-o" aria-hidden="true"></i> Claro<i class="fa fa-check" aria-hidden="true"></i></b><small>Fondo claro</small></div></button>
                    <button type="button" class="ce-tema" role="radio" aria-checked="false" data-tema="dark"><span class="ce-muestra oscuro" aria-hidden="true"><span><i></i><i></i></span></span><div><b><i class="fa fa-moon-o" aria-hidden="true"></i> Oscuro<i class="fa fa-check" aria-hidden="true"></i></b><small>Descansa la vista</small></div></button>
                    <button type="button" class="ce-tema" role="radio" aria-checked="false" data-tema="system"><span class="ce-muestra sistema" aria-hidden="true"><span><i></i><i></i></span></span><div><b><i class="fa fa-desktop" aria-hidden="true"></i> Dispositivo<i class="fa fa-check" aria-hidden="true"></i></b><small id="apSistema">Igual que el equipo</small></div></button>
                </div>
                <div class="ce-nota"><i class="fa fa-info-circle" aria-hidden="true"></i><span>Se aplica al instante y queda guardado en este navegador (vale para todas sus pestañas).</span></div>
            </div>
            <div class="ce-pie">
                <button type="button" class="btn ce-ir" data-dismiss="modal"><i class="fa fa-check"></i> Listo</button>
            </div>
        </div>
    </div>
</div>
