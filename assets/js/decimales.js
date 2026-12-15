/**
 * v1.98.0 (pedido del usuario: "que el máximo de decimales que se muestren sea 3, no que redondee"): las cantidades,
 * stocks y totales se muestran con 3 decimales como máximo, CORTANDO lo que sobra (2,34567 -> 2,345; 0,9999 -> 0,999).
 * Solo para mostrar: los cálculos y lo que se graba siguen con todos sus decimales.
 * Igual que cortar_decimales() de application/helpers/decimales_helper.php.
 */
(function (w) {
	/** Número cortado a 3 decimales (sin redondear). Antes limpia el ruido del computador (2,9999999999 -> 3). */
	w.restoCortar3 = function (n) {
		n = Number(n);
		if (!isFinite(n)) return 0;
		var s = n.toFixed(9), i = s.indexOf('.');
		var r = Number(i < 0 ? s : s.slice(0, i + 4));
		return r === 0 ? 0 : r;   // sin "-0"
	};
	/** Texto con coma decimal y punto de miles, hasta 3 decimales (sin ceros sobrantes): 1234,5 -> "1.234,5". */
	w.restoNumero3 = function (n) {
		return w.restoCortar3(n).toLocaleString('es-CL', { maximumFractionDigits: 3 });
	};
}(window));
