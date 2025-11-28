<?php
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Calendario UEFA Style</title>
<style>
:root {
  --azul: #003366;
  --naranja: #ff6600;
  --blanco: #ffffff;
  --gris: #f5f7fa;
}
body {
  font-family: 'Segoe UI', Arial, sans-serif;
  background: var(--gris);
  margin: 0;
  color: #333;
}
header {
  background: var(--azul);
  color: var(--blanco);
  padding: 16px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
}
header h1 {
  font-size: 20px;
  margin: 0;
}
.select {
  padding: 8px;
  border-radius: 4px;
  border: 1px solid #ccc;
}
.container {
  max-width: 1100px;
  margin: 16px auto;
  background: #fff;
  border-radius: 8px;
  box-shadow: 0 2px 8px rgba(0,0,0,.06);
  padding: 16px;
}
.table {
  width: 100%;
  border-collapse: collapse;
}
.table th {
  background: var(--azul);
  color: #fff;
  padding: 10px;
  font-size: 14px;
}
.table td {
  padding: 10px;
  border-bottom: 1px solid #eee;
  text-align: center;
  font-size: 14px;
}
.j-head {
  background: #eaf2ff;
  font-weight: bold;
  text-align: left;
}
.resultado {
  color: var(--naranja);
  font-weight: bold;
}
.spinner {
  display: none;
  text-align: center;
  padding: 20px;
}
.spinner.show {
  display: block;
}
.msg {
  padding: 12px;
  margin-bottom: 10px;
}
.msg.error {
  background: #ffe8e6;
  border-left: 4px solid #d93025;
}
.msg.info {
  background: #e8f0fe;
  border-left: 4px solid #1a73e8;
}
@media (max-width: 768px) {
  header {
    flex-direction: column;
    align-items: flex-start;
  }
  .table th, .table td {
    font-size: 12px;
    padding: 6px;
  }
}
</style>
</head>
<body>
<header>
  <h1 id="title">Calendario</h1>
  <select id="jornadaSel" class="select"></select>
</header>
<div class="container">
  <div id="msg" class="msg info">Selecciona una jornada para ver los partidos.</div>
  <div class="spinner" id="spinner">Cargando…</div>
  <table class="table">
    <thead>
      <tr>
        <th>Hora</th>
        <th>Local</th>
        <th>Visitante</th>
        <th>Resultado</th>
        <th>Campo</th>
      </tr>
    </thead>
    <tbody id="tbody"></tbody>
  </table>
</div>
<script>
const params = { cod_temporada: 21, cod_competicion: 29509377, cod_grupo: 29509378 };

document.addEventListener('DOMContentLoaded', async () => {
  const sel = document.getElementById('jornadaSel');
  const msg = document.getElementById('msg');
  const tbody = document.getElementById('tbody');
  const title = document.getElementById('title');
  const spinner = document.getElementById('spinner');

  try {
    spinner.classList.add('show');
    const res = await fetch(`calendario_data.php?cod_temporada=${params.cod_temporada}&cod_competicion=${params.cod_competicion}&cod_grupo=${params.cod_grupo}`);
    const data = await res.json();
    spinner.classList.remove('show');

    title.textContent = `${data.competicion} — ${data.grupo}`;

    if (!data.jornadas || !data.jornadas.length) {
      msg.className = 'msg error';
      msg.textContent = 'No hay jornadas.';
      return;
    }

    data.jornadas.forEach(j => {
      const opt = document.createElement('option');
      opt.value = j.codjornada;
      opt.textContent = `J${j.codjornada} — ${j.jornada}`;
      sel.appendChild(opt);
    });

    sel.value = data.jornadas[0].codjornada;
    renderTabla(data.jornadas[0]);

    sel.addEventListener('change', () => {
      const jSel = data.jornadas.find(j => j.codjornada === sel.value);
      renderTabla(jSel);
    });

    function renderTabla(jornada) {
      tbody.innerHTML = '';
      msg.className = 'msg info';
      msg.textContent = `Mostrando jornada ${jornada.jornada}`;

      const gruposPorFecha = {};
      jornada.equipos.forEach(p => {
        const fecha = p.fecha || 'Sin fecha';
        if (!gruposPorFecha[fecha]) gruposPorFecha[fecha] = [];
        gruposPorFecha[fecha].push(p);
      });

      Object.keys(gruposPorFecha).forEach(fecha => {
        const trHead = document.createElement('tr');
        trHead.className = 'j-head';
        trHead.innerHTML = `<td colspan="5">${fecha}</td>`;
        tbody.appendChild(trHead);

        gruposPorFecha[fecha].forEach(p => {
          const tr = document.createElement('tr');
          tr.innerHTML = `
            <td>${p.hora || '—'}</td>
            <td>${p.equipo_local}</td>
            <td>${p.equipo_visitante}</td>
            <td class="resultado">${(p.goles_casa !== null && p.goles_visitante !== null) ? p.goles_casa + ' - ' + p.goles_visitante : '—'}</td>
            <td>${p.campo}</td>
          `;
          tbody.appendChild(tr);
        });
      });
    }
  } catch (e) {
    spinner.classList.remove('show');
    msg.className = 'msg error';
    msg.textContent = 'Error al cargar calendario.';
    console.error(e);
  }
});
</script>
</body>
</html>