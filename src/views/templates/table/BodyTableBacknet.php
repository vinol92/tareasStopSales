<?php

/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */
?>

<tbody>
    <?php if (!empty($logs)) : ?>
        <?php foreach ($logs as $log) : ?>
            <?php
            preg_match('/\[(.*?)\] \[(.*?)\] \[backnet\] (.*)/', $log, $matches);
            if (count($matches) < 4) {
                continue;
            }

            $fecha = $matches[1];
            $nivel = $matches[2];
            $mensaje = $matches[3];
            $mensajeCorto = '';
            if (stripos($mensaje, 'Procesando COSTE') !== false) {
                $mensajeCorto = 'Procesando COSTE';
            } elseif (stripos($mensaje, 'Procesando VENTA') !== false) {
                $mensajeCorto = 'Procesando VENTA';
            }

            preg_match('/ID (\d+)/', $mensaje, $batchIdMatch);
            preg_match('/USUARIO\[(.*?)\]/', $mensaje, $userMatch);
            preg_match('/CODEDI\[(.*?)\s*-\s*(.*?)\]/', $mensaje, $codediMatch);
            preg_match('/TTOO\[([^\]]+?)\s*-\s*([^\]]+?)\]/', $mensaje, $ttooMatch);
            preg_match('/CRT\[(.*?)\s*-\s*(.*?)\]/', $mensaje, $crtMatch);
            preg_match('/ACO\[(.*?)\s*-\s*(.*?)\]/', $mensaje, $acoMatch);
            preg_match('/FECHAS\[(.*?)\s*\|\s*(.*?)\]/', $mensaje, $fechaMatch);
            preg_match('/MENSAJE\[(.+)\]$/', $mensaje, $errorMsgMatch);

            $batchId = $batchIdMatch[1] ?? 'SIN DATOS';
            $username = $userMatch[1] ?? 'SIN DATOS';

            $buildingId = $codediMatch[1] ?? 'SIN DATOS';
            $buildingName = $codediMatch[2] ?? 'SIN DATOS';

            $agencyId = $ttooMatch[1] ?? 'SIN DATOS (Es solo coste)';
            $agencyName = $ttooMatch[2] ?? 'SIN DATOS (Es solo coste)';

            $contractId = $crtMatch[1] ?? 'SIN DATOS';
            $contractName = $crtMatch[2] ?? 'SIN DATOS';

            $accommodationCode = $acoMatch[1] ?? 'SIN DATOS';
            $accommodationName = $acoMatch[2] ?? 'SIN DATOS';

            $startDate = $fechaMatch[1] ?? 'SIN DATOS';
            $endDate = $fechaMatch[2] ?? 'SIN DATOS';
            ?>
            <tr <?= ($nivel === 'ERROR') ? 'style="background-color:#f5b7b1;"' : 'style="background-color:#a9dfbf;"' ?>>
                <td><?= htmlspecialchars($fecha) ?></td>
                <td><?= htmlspecialchars($batchId) ?></td>
                <td><?= htmlspecialchars($username) ?></td>
                <td><?= htmlspecialchars($nivel) ?></td>
                <td><?= htmlspecialchars($buildingId) ?></td>
                <td><?= htmlspecialchars($buildingName) ?></td>
                <td><?= htmlspecialchars($agencyId) ?></td>
                <td><?= htmlspecialchars($agencyName) ?></td>
                <td><?= htmlspecialchars($contractId) ?></td>
                <td><?= htmlspecialchars($contractName) ?></td>
                <td><?= htmlspecialchars($accommodationCode) ?></td>
                <td><?= htmlspecialchars($accommodationName) ?></td>
                <td><?= htmlspecialchars($startDate) ?></td>
                <td><?= htmlspecialchars($endDate) ?></td>
                <td><?= htmlspecialchars(!empty($errorMsgMatch[1]) ? $errorMsgMatch[1] : $mensajeCorto) ?></td>
            </tr>
        <?php endforeach; ?>
    <?php else : ?>
        <tr>
            <td colspan="15">No hay logs disponibles.</td>
        </tr>
    <?php endif; ?>
</tbody>