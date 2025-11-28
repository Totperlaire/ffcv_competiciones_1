<?php
// Configuración de errores
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
  <meta http-equiv="Pragma" content="no-cache">
  <meta http-equiv="Expires" content="0">
  <title>Consulta de Clubes y Equipos — FFCV</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">
  
  <link rel="stylesheet" href="style.css"> 
  
</head>
<body>

    <header class="main-header">
        <div class="container-wide">
            <div class="header-content">
                <div class="logo"><a href="#"><img src="./img/logo_ffcv.png" alt="FFCV"></a></div>
                <div class="header-right">
                    <nav class="main-nav">
                        <ul>
                            <li><a href="#" data-target="partidos" class="active">Partidos</a></li>
                            <li><a href="#" data-target="clasificaciones">Clasificaciones</a></li>
                            <li><a href="#" data-target="sanciones">Sanciones</a></li>
                            <li><a href="#">Estadisticas</a></li>
                            <li><a href="https://ffcv.es/wp/noticias/">Noticias</a></li>
                        </ul>
                    </nav>
                </div>
            </div>
            <div class="title-search-row">
                <h1 id="current-page-title">Partidos y Resultados</h1>
                <div id="club-search-container">
                    <input type="text" id="club-search" placeholder="Buscar club..." autocomplete="off">
                    <div id="club-results"></div>
                </div>
            </div>
        </div>
    </header>
    
    <section id="comp-debug-section" class="container-wide">
        <div class="filters-top-row">
            <div class="filter-group"><label>Temporada</label><select id="sel-temporada"></select></div>
            <div class="filter-group"><label>Categoría</label><select id="sel-categoria" disabled></select></div>
            <div class="filter-group"><label>Competición</label><select id="sel-competicion" disabled></select></div>
            <div class="filter-group"><label>Grupo</label><select id="sel-grupo" disabled></select></div>
            <select id="sel-jornada" style="display:none;"></select>
        </div>

        <h3 id="res-titulo" style="display:none;"></h3>

        <div id="carousel-wrapper" class="carousel-wrapper" style="display:none;">
            <button class="nav-arrow" id="btn-prev">&#10094;</button>
            <div id="jornadas-carousel" class="jornadas-carousel-container"></div>
            <button class="nav-arrow" id="btn-next">&#10095;</button>
        </div>
        
        <div id="view-clasificaciones" class="table-container" style="display:none;"></div>
        <div id="view-partidos" class="matches-grid" style="display:none;"></div>
        <div id="view-sanciones" class="sanciones-container" style="display:none;"></div>
        <div id="empty-msg" class="no-data-message" style="display:none;">No hay datos.</div>
    </section>

    <div id="club-detail-container" class="container-wide" style="display:none;"></div>

    <script>
        // --- ESTADO Y ELEMENTOS ---
        let STATE = { 
            allComps: [], 
            view: 'partidos', 
            autoSelectIdx: { partidos: 0, clasificaciones: 0, sanciones: 0 },
            sancionesPagina: 1,
            sancionesPorPagina: 6
        };
        const ui = {
            selTemp: document.getElementById('sel-temporada'), selCat: document.getElementById('sel-categoria'),
            selComp: document.getElementById('sel-competicion'), selGrup: document.getElementById('sel-grupo'),
            selJor: document.getElementById('sel-jornada'), 
            carouselBox: document.getElementById('carousel-wrapper'),
            carousel: document.getElementById('jornadas-carousel'),
            viewClas: document.getElementById('view-clasificaciones'), viewPart: document.getElementById('view-partidos'),
            viewSanc: document.getElementById('view-sanciones'),
            title: document.getElementById('current-page-title'), subTitle: document.getElementById('res-titulo'), 
            empty: document.getElementById('empty-msg'), clubDetailContainer: document.getElementById('club-detail-container'),
            compDebugSection: document.getElementById('comp-debug-section')
        };
        
        // --- UTILS ---
        function debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }
        
        async function apiFetch(url, allowCache = false) {
            try { 
                const controller = new AbortController();
                const timeoutId = setTimeout(() => controller.abort(), 8000);
                
                const opts = {
                    cache: allowCache ? 'default' : 'no-cache',
                    signal: controller.signal,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                };
                
                const r = await fetch(url, opts);
                clearTimeout(timeoutId);
                return await r.json(); 
            } catch (e) { 
                console.warn('API fetch error:', e);
                return []; 
            }
        }
        
        // Cache para evitar llamadas repetidas
        const CACHE = { 
            temps: null,
            sanciones: {}, 
            comps: {},
            jornadas: {}, // Cache para jornadas por grupo
            results: {},  // Cache para partidos: "grupo_jornada": data
            clasi: {}     // Cache para clasificaciones: "grupo_jornada": html
        };
        
        function extraerDatos(json) {
            if (!json) return [];
            if (Array.isArray(json)) return json;
            if (json.clasificaciones) return json.clasificaciones;
            if (json.partidos) return json.partidos;
            const v = Object.values(json);
            for (let val of v) if (Array.isArray(val) && val.length) return val;
            return [];
        }
        function parseDate(str) {
            if (!str) return null;
            let p; if (str.includes('/')) p=str.split('/'); else if(str.includes('-')) p=str.split('-'); else return null;
            if (p.length<3) return null;
            return p[0].length===4 ? new Date(p[0],p[1]-1,p[2]) : new Date(p[2],p[1]-1,p[0]);
        }
        
        // --- LOADING OVERLAY ---
        function showLoading(message = 'Cargando...') {
            let overlay = document.getElementById('loading-overlay');
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.id = 'loading-overlay';
                overlay.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 28, 71, 0.8); z-index: 9999; display: flex; align-items: center; justify-content: center; color: white; font-size: 20px; font-weight: 700;';
                document.body.appendChild(overlay);
            }
            overlay.innerHTML = `<div style="text-align: center;"><div style="border: 4px solid #f3f3f3; border-top: 4px solid #D8641C; border-radius: 50%; width: 50px; height: 50px; animation: spin 1s linear infinite; margin: 0 auto 20px;"></div>${message}</div>`;
            overlay.style.display = 'flex';
            
            // Añadir animación CSS si no existe
            if (!document.getElementById('loading-animation-style')) {
                const style = document.createElement('style');
                style.id = 'loading-animation-style';
                style.textContent = '@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }';
                document.head.appendChild(style);
            }
        }
        
        function hideLoading() {
            const overlay = document.getElementById('loading-overlay');
            if (overlay) {
                overlay.style.display = 'none';
            }
        }
        
        // --- FICHA DE JUGADOR ---
        let modalAbierto = false; // Flag para evitar múltiples aperturas
        
        async function mostrarFichaJugador(codLicencia, nombre, equipo = '', foto = '') {
            // Prevenir múltiples aperturas simultáneas
            if (modalAbierto) {
                console.log('Modal ya está abierto, ignorando llamada');
                return;
            }
            
            modalAbierto = true;
            
            const modal = document.getElementById('jugadorModal');
            const modalContent = document.getElementById('jugadorModalContent');
            
            // Mostrar loading
            modal.style.display = 'flex';
            modalContent.innerHTML = '<div class="loading-overlay" style="position: relative; min-height: 300px;"><div class="spinner"></div></div>';
            
            try {
                console.log('=== LLAMANDO A LA API ===');
                console.log('cod_licencia:', codLicencia);
                
                const response = await fetch(`jugador_api.php?cod_licencia=${encodeURIComponent(codLicencia)}`);
                const data = await response.json();
                
                console.log('=== RESPUESTA DE LA API (COMPLETA) ===');
                console.log(JSON.stringify(data, null, 2));
                console.log('=======================================');
                
                if (data.error) {
                    throw new Error(data.error);
                }
                
                renderPlayerCardInModal(data, modalContent);
            } catch (error) {
                console.error('Error al cargar ficha:', error);
                modalContent.innerHTML = `
                    <div style="padding: 40px; text-align: center;">
                        <h2 style="color: #dc3545;">Error al cargar datos</h2>
                        <p>No se pudieron cargar los datos del jugador.</p>
                        <p style="font-size: 14px; color: #666;">${error.message}</p>
                    </div>
                `;
            } finally {
                modalAbierto = false; // Liberar el flag al terminar
            }
        }
        
        function renderPlayerCardInModal(data, container) {
            console.log('=== RENDERIZANDO FICHA ===');
            console.log('Data recibida:', data);
            
            // Extraer datos con los nombres exactos de la API
            const jugador = data.jugador || data.datos || data;
            const estadisticas = data.estadisticas || {};
            
            console.log('Jugador extraído:', jugador);
            console.log('Estadísticas extraídas:', estadisticas);
            
            // Nombres de campos según la API: eDAD, fOTO, nombre_jugador, equipo, escudo_equipo, 
            // competicion, grupo, posicion_jugador, dorsal_jugador
            const edad = jugador.eDAD || jugador.edad || 'N/D';
            const foto = jugador.fOTO || jugador.foto || jugador.fotografia || '';
            const nombreJugador = jugador.nombre_jugador || jugador.nombre || 'Nombre no disponible';
            const equipoJugador = jugador.equipo || 'Equipo no disponible';
            const escudoEquipo = jugador.escudo_equipo || jugador.escudo || '';
            const competicion = jugador.competicion || estadisticas.competicion || 'Competición';
            const grupo = jugador.grupo || estadisticas.grupo || '';
            const posicion = jugador.posicion_jugador || jugador.posicion || 'Posición no especificada';
            const dorsal = jugador.dorsal_jugador || jugador.dorsal || '';
            
            // Estadísticas
            const partidos = estadisticas.partidos || jugador.partidos || 0;
            const amarillas = estadisticas.tarjetas_amarillas || jugador.tarjetas_amarillas || 0;
            const rojas = estadisticas.tarjetas_rojas || jugador.tarjetas_rojas || 0;
            
            console.log('=== CAMPOS FINALES ===');
            console.log({
                edad, foto: foto ? 'SI' : 'NO', nombreJugador, equipoJugador,
                escudoEquipo: escudoEquipo ? 'SI' : 'NO', competicion, grupo,
                posicion, dorsal, partidos, amarillas, rojas
            });
            console.log('====================');
            
            // Función para asegurar que es string
            const toString = (val) => {
                if (val === null || val === undefined) return '';
                if (typeof val === 'object') return JSON.stringify(val);
                return String(val);
            };
            
            // Preparar foto con fallback a avatar con iniciales
            let fotoSrc = '';
            let hasValidPhoto = false;
            
            if (foto) {
                const fotoStr = toString(foto);
                if (fotoStr && fotoStr !== 'null' && fotoStr !== 'undefined') {
                    if (fotoStr.startsWith('data:') || fotoStr.startsWith('http')) {
                        fotoSrc = fotoStr;
                        hasValidPhoto = true;
                    } else if (fotoStr.length > 100) {
                        fotoSrc = `data:image/jpeg;base64,${fotoStr}`;
                        hasValidPhoto = true;
                    }
                }
            }
            
            // Si no hay foto válida, usar avatar con iniciales del jugador
            if (!hasValidPhoto) {
                const nombre = toString(nombreJugador);
                fotoSrc = `https://ui-avatars.com/api/?name=${encodeURIComponent(nombre)}&size=200&background=0066cc&color=fff&bold=true&font-size=0.4`;
            }
            
            // Generar tarjetas visuales
            const generateCards = (count, color) => {
                const cards = [];
                const maxCards = Math.min(count, 10);
                for (let i = 0; i < maxCards; i++) {
                    cards.push(`<div class="card-icon ${color}"></div>`);
                }
                if (count > 10) {
                    cards.push(`<span style="margin-left: 5px; color: #666;">+${count - 10}</span>`);
                }
                return cards.join('');
            };
            
            container.innerHTML = `
                <div class="player-card-container">
                    <div class="player-header">
                        <div class="player-header-content">
                            <div class="player-photo-wrapper">
                                <img src="${fotoSrc}" alt="${toString(nombreJugador)}" class="player-photo"
                                     onerror="this.onerror=null; this.src='https://ui-avatars.com/api/?name=${encodeURIComponent(toString(nombreJugador))}&size=200&background=666&color=fff&bold=true'">
                                ${dorsal ? `<div class="player-dorsal">${toString(dorsal)}</div>` : ''}
                            </div>
                            <div class="player-info">
                                <h1 class="player-name">${toString(nombreJugador)}</h1>
                                <div class="player-position">${toString(posicion)}</div>
                                <div class="player-team-info">
                                    ${escudoEquipo ? `<img src="${toString(escudoEquipo)}" alt="Escudo" class="team-shield" onerror="this.style.display='none'">` : ''}
                                    <div class="team-details">
                                        <div class="team-name">${toString(equipoJugador)}</div>
                                        <div class="competition-info">
                                            ${toString(competicion)}${grupo ? ' - ' + toString(grupo) : ''}
                                        </div>
                                    </div>
                                    ${edad !== 'N/D' ? `<div class="player-age-badge">${toString(edad)} años</div>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="player-stats">
                        <h2 class="stats-title">Estadísticas</h2>
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-value">${toString(partidos)}</div>
                                <div class="stat-label">Partidos Jugados</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value">${toString(amarillas)}</div>
                                <div class="stat-label">Tarjetas Amarillas</div>
                                <div class="cards-display">${generateCards(Number(amarillas) || 0, 'yellow')}</div>
                            </div>
                            <div class="stat-card">
                                <div class="stat-value">${toString(rojas)}</div>
                                <div class="stat-label">Tarjetas Rojas</div>
                                <div class="cards-display">${generateCards(Number(rojas) || 0, 'red')}</div>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }
        
        function volverACompeticiones() {
            ui.clubDetailContainer.style.display = 'none';
            ui.compDebugSection.style.display = 'block';
            
            // Restaurar título
            if (STATE.view === 'partidos') ui.title.textContent = 'Partidos y Resultados';
            else if (STATE.view === 'clasificaciones') ui.title.textContent = 'Clasificaciones';
            else if (STATE.view === 'sanciones') ui.title.textContent = 'Sanciones';
        }

        // --- LÓGICA DE NAVEGACIÓN CARRUSEL ---
        document.getElementById('btn-prev').addEventListener('click', () => {
            ui.carousel.scrollBy({ left: -250, behavior: 'smooth' });
        });
        document.getElementById('btn-next').addEventListener('click', () => {
            ui.carousel.scrollBy({ left: 250, behavior: 'smooth' });
        });

        // --- CARGA ---
        async function init() {
            // Usar cache si existe
            if (CACHE.temps) {
                renderTemporadas(CACHE.temps);
                return;
            }
            
            // Cargar temporadas primero (muy rápido)
            const tempsData = await apiFetch('temporadas_debug.php', true);
            const temps = extraerDatos(tempsData).sort((a,b) => b.cod_temporada - a.cod_temporada);
            CACHE.temps = temps;
            
            // Obtener ID de temporada actual (la primera después de ordenar)
            const tempIdActual = temps.length > 0 ? temps[0].cod_temporada : null;
            
            // Cargar competiciones en paralelo mientras renderizamos temporadas
            if (tempIdActual) {
                const compsPromise = apiFetch(`competiciones_debug.php?cod_temporada=${tempIdActual}`, true);
                
                // Renderizar temporadas inmediatamente
                renderTemporadas(temps);
                
                // Esperar competiciones y guardar en caché
                const compsData = await compsPromise;
                const comps = extraerDatos(compsData);
                CACHE.comps[tempIdActual] = comps;
                STATE.allComps = comps;
                
                // Renderizar el resto si la temporada seleccionada sigue siendo la actual
                if (ui.selTemp.value == tempIdActual) {
                    renderCategorias();
                }
            } else {
                renderTemporadas(temps);
            }
        }
        
        function renderTemporadas(temps) {
            ui.selTemp.innerHTML = '';
            temps.forEach(t => {
                let o = document.createElement('option'); 
                o.value = t.cod_temporada; 
                o.textContent = (t.nombre_temporada||t.nombre).replace(/\(\d+\)/g,'').trim();
                ui.selTemp.appendChild(o);
            });
            
            if (temps.length) { 
                ui.selTemp.selectedIndex = 0; 
                
                // Si ya tenemos las competiciones en caché, renderizar inmediatamente
                const tempId = ui.selTemp.value;
                if (CACHE.comps[tempId]) {
                    STATE.allComps = CACHE.comps[tempId];
                    renderCategorias();
                } else {
                    loadComps();
                }
            }
        }

        async function loadComps(tempId = null, preload = false) {
            const tempIdToUse = tempId || ui.selTemp.value;
            
            // Usar cache si existe para esta temporada
            if (CACHE.comps[tempIdToUse]) {
                STATE.allComps = CACHE.comps[tempIdToUse];
                if (!preload) renderCategorias();
                return;
            }
            
            // Solo mostrar "Cargando" si no es preload
            if (!preload) {
                ui.selCat.disabled=true;
                ui.selComp.disabled=true; 
                ui.selGrup.disabled=true; 
                ui.carouselBox.style.display='none';
            }
            
            // Permitir caché HTTP para competiciones (datos relativamente estáticos)
            const data = await apiFetch(`competiciones_debug.php?cod_temporada=${tempIdToUse}`, true);
            STATE.allComps = extraerDatos(data);
            CACHE.comps[tempIdToUse] = STATE.allComps;
            
            if (!preload) renderCategorias();
        }
        
        function renderCategorias() {
            let cats = new Map();
            STATE.allComps.forEach(c => cats.set(c.cod_grupo_categoria, c.nombre_grupo_categoria));
            const sorted = Array.from(cats.entries()).sort((a,b)=>a[0]-b[0]);

            ui.selCat.innerHTML = '';
            sorted.forEach(([id, n]) => { let o=document.createElement('option'); o.value=n; o.textContent=n; ui.selCat.appendChild(o); });
            
            ui.selCat.disabled=false;
            
            if(sorted.length) { 
                ui.selCat.selectedIndex=0; 
                // Ejecutar filterComps sincrónicamente para carga instantánea
                filterCompsSync();
            }
        }

        function filterCompsSync() {
            let filtered = STATE.allComps.filter(c => c.nombre_grupo_categoria === ui.selCat.value);
            
            const getO = (o) => { let v = o.Orden??o.orden; return (v!==undefined && v!=="") ? parseInt(v) : 9999; };
            filtered.sort((a,b) => { let oA=getO(a), oB=getO(b); return oA===oB ? (a.nombre||'').localeCompare(b.nombre||'') : oA-oB; });

            ui.selComp.innerHTML = '';
            filtered.forEach(c => {
                let o = document.createElement('option'); o.value = c.codigo||c.cod_competicion; o.textContent=c.nombre||c.Nombre;
                ui.selComp.appendChild(o);
            });
            ui.selComp.disabled=false;
            
            if(filtered.length) { 
                ui.selComp.selectedIndex=0; 
                // Cargar grupos después (única llamada async necesaria)
                loadGrupos();
            }
        }

        function filterComps() {
            ui.selComp.disabled=true; ui.selGrup.disabled=true; ui.carouselBox.style.display='none';
            filterCompsSync();
        }

        async function loadGrupos() {
            ui.selGrup.disabled=true; 
            ui.carouselBox.style.display='none';
            
            const data = await apiFetch(`grupos_debug.php?cod_competicion=${ui.selComp.value}`);
            const grps = extraerDatos(data);
            
            ui.selGrup.innerHTML='';
            grps.forEach(g=>{ 
                let o=document.createElement('option'); 
                o.value=g.codigo||g.cod_grupo; 
                o.textContent=g.nombre||'Grupo'; 
                ui.selGrup.appendChild(o); 
            });
            
            ui.selGrup.disabled=false;
            
            if(grps.length) { 
                ui.selGrup.selectedIndex=0;
                // Para sanciones, cargar fechas de comité; para otros, cargar jornadas
                if (STATE.view === 'sanciones') {
                    loadFechasComite();
                } else {
                    loadJornadas();
                }
            } else { 
                ui.empty.style.display='block'; 
                ui.empty.textContent='Sin grupos'; 
            }
        }

        async function loadJornadas() {
            const grp = ui.selGrup.value;
            
            // Si venimos de sanciones, forzar recarga limpiando el caché
            const vienesDeSanciones = ui.carousel.querySelector('.jor-item .jor-num')?.textContent === 'Comité';
            
            // Verificar si ya están cargadas las jornadas en el DOM (pero NO si venimos de sanciones)
            if (!vienesDeSanciones && ui.selJor.options.length > 0 && CACHE.jornadas[grp]) {
                // Ya tenemos las jornadas en el DOM, solo actualizar selección
                const targetIdx = (STATE.view === 'partidos') 
                    ? STATE.autoSelectIdx.partidos 
                    : STATE.autoSelectIdx.clasificaciones;
                
                if (targetIdx < ui.selJor.options.length) {
                    ui.selJor.selectedIndex = targetIdx;
                    if (ui.carousel.children[targetIdx]) {
                        updateActive(ui.carousel.children[targetIdx]);
                    }
                    ui.carouselBox.style.display = 'flex';
                    render();
                    return;
                }
            }
            
            ui.carouselBox.style.display='none'; ui.carousel.innerHTML=''; ui.selJor.innerHTML='';
            const data = await apiFetch(`jornadas_debug.php?cod_grupo=${grp}`);
            const jors = extraerDatos(data);
            
            if (!jors.length) { 
                ui.empty.style.display='block'; 
                ui.empty.textContent='No hay jornadas'; 
                return; 
            }
            
            // Guardar en caché
            CACHE.jornadas[grp] = jors;
            
            const today = new Date(); today.setHours(0,0,0,0);
            let bestNext=0, minDiff=Infinity, bestComp=0, maxDiff=-Infinity;
            
            // Crear fragmento para optimizar renderizado
            const selectFragment = document.createDocumentFragment();
            const carouselFragment = document.createDocumentFragment();

            jors.forEach((j, idx) => {
                let code = j.cod_jornada||j.codigo;
                let fecha = j.fecha_jornada||j.fecha||'';
                let nom = j.nombre_jornada||j.Nombre||('Jornada '+(idx+1));
                
                // 1. SELECT OCULTO
                let o = document.createElement('option'); 
                o.value=code; 
                o.textContent=nom; 
                o.dataset.fecha = fecha; 
                selectFragment.appendChild(o);

                // 2. CARRUSEL ITEM
                let item = document.createElement('div'); 
                item.className='jor-item';
                item.dataset.idx = idx;
                item.dataset.code = code;
                item.innerHTML = `<span class="jor-num">${nom.replace('Jornada','J').trim()}</span>
                                  <span class="jor-date">${fecha}</span>`;
                carouselFragment.appendChild(item);

                // Cálculo jornada
                if(fecha) {
                    let d = parseDate(fecha);
                    if(d){
                        let diff = d-today;
                        if(diff>=0 && diff<minDiff) { minDiff=diff; bestNext=idx; }
                        else if(diff<0 && diff>maxDiff) { maxDiff=diff; bestComp=idx; }
                    }
                }
            });
            
            // Añadir todo de una vez (más rápido)
            ui.selJor.appendChild(selectFragment);
            ui.carousel.appendChild(carouselFragment);
            
            // Event delegation: un solo listener para todos los items
            ui.carousel.onclick = (e) => {
                const item = e.target.closest('.jor-item');
                if (item) {
                    ui.selJor.value = item.dataset.code;
                    updateActive(item);
                    render();
                }
            };

            // Selecciona el índice correcto
            const finalNextIdx = (minDiff === Infinity) ? bestComp : bestNext;
            const finalCompletedIdx = (maxDiff === -Infinity) ? 0 : bestComp;

            STATE.autoSelectIdx = { partidos: finalNextIdx, clasificaciones: finalCompletedIdx };
            
            let targetIdx = (STATE.view === 'partidos') ? finalNextIdx : finalCompletedIdx;
            
            ui.selJor.selectedIndex = targetIdx;
            ui.carouselBox.style.display='flex';
            
            let targetItem = ui.carousel.children[targetIdx];
            updateActive(targetItem);
            
            setTimeout(()=>targetItem.scrollIntoView({behavior:'smooth', inline:'center', block:'nearest'}), 100);
            render();
        }

        // --- CARGAR FECHAS DE COMITÉ (PARA SANCIONES) ---
        async function loadFechasComite() {
            const temp = ui.selTemp.value;
            const comp = ui.selComp.value;
            if(!temp || !comp) return;

            const grupoNombre = ui.selGrup.options[ui.selGrup.selectedIndex]?.text || '';
            const cacheKey = `${temp}_${comp}_${grupoNombre}`;
            
            // Mostrar mensaje de carga visible
            ui.empty.style.display = 'block';
            ui.empty.innerHTML = `
                <div style="display:flex;align-items:center;justify-content:center;gap:16px;">
                    <div class="loader" style="width:32px;height:32px;border:4px solid #eee;border-top:4px solid #D8641C;border-radius:50%;animation:spin 1s linear infinite;"></div>
                    <div style="font-size:1.1em;font-weight:500;color:#1a2a4a;">
                        Por favor, espere.<br>
                        Estamos consultando las sanciones del grupo <b>${grupoNombre}</b>.<br>
                        Esto puede tardar unos segundos si la competición tiene muchos grupos.
                    </div>
                </div>
                <style>@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }</style>
            `;
            ui.viewSanc.innerHTML = '';
            ui.carouselBox.style.display = 'none';

            // Usar caché si existe
            if (CACHE.sanciones[cacheKey]) {
                ui.empty.style.display = 'none';
                renderFechasComite(CACHE.sanciones[cacheKey]);
                return;
            }

            const url = `sanciones_filtradas.php?cod_temporada=${temp}&codcompeticion=${comp}&grupo=${encodeURIComponent(grupoNombre)}`;
            // Aumentar el timeout a 60 segundos para competiciones grandes
            const data = await apiFetch(url, false, 60000);

            if (!data || !data.sanciones || !Array.isArray(data.sanciones)) {
                ui.carouselBox.style.display = 'none';
                ui.empty.style.display = 'block';
                ui.empty.textContent = 'No hay sanciones.';
                return;
            }

            // Guardar en caché
            ui.empty.style.display = 'none';
            CACHE.sanciones[cacheKey] = data;
            renderFechasComite(data);
        }

        function renderFechasComite(data) {
            // Extraer fechas únicas
            const fechasSet = new Set();
            
            if (data.sanciones && Array.isArray(data.sanciones)) {
                data.sanciones.forEach(sancion => {
                    if (sancion.fecha_comite) {
                        fechasSet.add(sancion.fecha_comite);
                    }
                });
            }

            const fechas = Array.from(fechasSet).sort((a, b) => {
                const dateA = parseDate(a);
                const dateB = parseDate(b);
                return dateB - dateA;
            });

            if (fechas.length === 0) {
                ui.carouselBox.style.display = 'none';
                ui.empty.style.display = 'block';
                ui.empty.textContent = 'No hay suspensiones en esta competición';
                return;
            }

            // Limpiar y preparar
            ui.selJor.innerHTML = '';
            ui.carousel.innerHTML = '';

            // Crear fragmentos
            const selectFragment = document.createDocumentFragment();
            const carouselFragment = document.createDocumentFragment();

            fechas.forEach((fecha, idx) => {
                // Formatear fecha a dd/mm/yyyy
                let fechaFormateada = fecha;
                const d = parseDate(fecha);
                if (d) {
                    fechaFormateada = String(d.getDate()).padStart(2, '0') + '/' + 
                                     String(d.getMonth() + 1).padStart(2, '0') + '/' + 
                                     d.getFullYear();
                }
                // SELECT OCULTO
                let o = document.createElement('option');
                o.value = fecha;
                o.textContent = fechaFormateada;
                selectFragment.appendChild(o);

                // CARRUSEL ITEM
                let item = document.createElement('div');
                item.className = 'jor-item';
                item.dataset.idx = idx;
                item.dataset.code = fecha;
                item.innerHTML = `<span class="jor-num">Comité</span>
                                  <span class="jor-date">${fechaFormateada}</span>`;
                if (idx === 0) item.classList.add('active'); // Marcar la más reciente a la izquierda
                carouselFragment.appendChild(item);
            });

            ui.selJor.appendChild(selectFragment);
            ui.carousel.appendChild(carouselFragment);

            // Event delegation
            ui.carousel.onclick = (e) => {
                const item = e.target.closest('.jor-item');
                if (item) {
                    ui.selJor.value = item.dataset.code;
                    updateActive(item);
                    render();
                }
            };

            // Seleccionar la fecha más reciente (primera)
            const firstIdx = 0;
            STATE.autoSelectIdx.sanciones = firstIdx;
            ui.selJor.selectedIndex = firstIdx;
            ui.carouselBox.style.display = 'flex';

            let targetItem = ui.carousel.children[firstIdx];
            updateActive(targetItem);

            setTimeout(() => targetItem.scrollIntoView({behavior: 'smooth', inline: 'center', block: 'nearest'}), 100);
            render();
        }

        function updateActive(item) {
            for(let c of ui.carousel.children) c.classList.remove('active');
            if(item) item.classList.add('active');
        }
        
        // --- PAGINACIÓN DE SANCIONES ---
        function cambiarPaginaSanciones(nuevaPagina) {
            STATE.sancionesPagina = nuevaPagina;
            render();
        }

        // --- RENDERIZADO ---
        async function render() {
            const grp = ui.selGrup.value; const jor = ui.selJor.value;
            if(!grp || !jor) return;
            
            // Resetear paginación si cambió la jornada/fecha
            if (STATE.view === 'sanciones' && STATE.lastJornada !== jor) {
                STATE.sancionesPagina = 1;
                STATE.lastJornada = jor;
            }

            const cacheKey = `${grp}_${jor}`;


            // TÍTULO UNIFICADO: Competición - Grupo, Jornada/Reunión del Comité de Competición del [fecha]
            const tComp = ui.selComp.options[ui.selComp.selectedIndex]?.text || '';
            const tGrup = ui.selGrup.options[ui.selGrup.selectedIndex]?.text || '';
            const jorRaw = ui.selJor.value;
            let fechaFormateada = jorRaw;
            let numJornada = '';
            // Si la jornada es una fecha (sanciones), formatear dd-mm-yyyy
            if (jorRaw && jorRaw.includes('-')) {
                const partes = jorRaw.split('-');
                if (partes.length === 3) {
                    fechaFormateada = `${partes[2]}-${partes[1]}-${partes[0]}`;
                }
            }
            // Si la jornada es un número (partidos/clasificaciones), extraer número y buscar fecha
            if (STATE.view !== 'sanciones' && ui.selJor.selectedIndex >= 0) {
                numJornada = ui.selJor.options[ui.selJor.selectedIndex]?.text || '';
                // Buscar fecha en el texto si existe (ej: 'Jornada 5 - 12/03/2024')
                const match = numJornada.match(/(\d+)[^\d]*(\d{2}[\/\-]\d{2}[\/\-]\d{4})?/);
                if (match) {
                    numJornada = match[1];
                    if (match[2]) fechaFormateada = match[2];
                }
            }

            let tituloCabecera = '';
            if (STATE.view === 'sanciones') {
                tituloCabecera = `${tComp} - ${tGrup}, Reunión del Comité de Competición del ${fechaFormateada}`;
            } else {
                // Formato solicitado: Competición, Grupo, Jornada [número]
                tituloCabecera = `${tComp}, ${tGrup}, Jornada ${numJornada}`;
            }
            ui.subTitle.innerHTML = `<span style="font-size:1.3em;font-weight:700;color:#1a2a4a;text-transform:none;">${tituloCabecera}</span>`;
            ui.subTitle.style.display = 'block';

            ui.viewClas.style.display='none'; ui.viewPart.style.display='none'; ui.viewSanc.style.display='none'; ui.empty.style.display='none';

            if(STATE.view === 'sanciones') {
                ui.viewSanc.style.display='block';
                
                // Para sanciones, jor contiene la fecha_comite
                const temp = ui.selTemp.value;
                const comp = ui.selComp.value;
                const grupoNombre = ui.selGrup.options[ui.selGrup.selectedIndex]?.text || '';
                const sancionesKey = `${temp}_${comp}_${grupoNombre}`;
                // Obtener datos de sanciones del caché
                const sancionesData = CACHE.sanciones[sancionesKey];
                
                if (!sancionesData || !sancionesData.sanciones) {
                    ui.viewSanc.innerHTML=''; 
                    ui.empty.style.display='block'; 
                    ui.empty.textContent='No hay sanciones.'; 
                    return;
                }
                
                // Filtrar sanciones por fecha_comite seleccionada y recopilar todas las filas
                const sancionesFiltradas = sancionesData.sanciones.filter(s => s.fecha_comite === jor);
                
                if (sancionesFiltradas.length === 0) {
                    ui.viewSanc.innerHTML=''; 
                    ui.empty.style.display='block'; 
                    ui.empty.textContent='No hay sanciones para esta fecha de comité.'; 
                    return;
                }
                
                // Recopilar todas las filas
                let todasLasFilas = [];
                
                sancionesFiltradas.forEach(sancion => {
                    if (sancion.grupos && Array.isArray(sancion.grupos)) {
                        sancion.grupos.forEach(grupo => {
                            // Jugadores sancionados
                            if (grupo.jugadores_sancionados && Array.isArray(grupo.jugadores_sancionados)) {
                                grupo.jugadores_sancionados.forEach(j => {
                                    // Verificación defensiva adicional - solo suspensiones
                                    const tipoMotivo = (j.tipo_motivo || '').toLowerCase();
                                    if ((tipoMotivo.includes('suspensión') || tipoMotivo.includes('suspension')) &&
                                        !tipoMotivo.includes('amonestación') && !tipoMotivo.includes('amonestacion')) {
                                        todasLasFilas.push({
                                            tipo: 'jugador',
                                            foto: j.foto || '',
                                            nombre: j.nombre || '',
                                            equipo: j.equipo || '',
                                            tipo_licencia: j.tipo_licencia || '',
                                            articulo: j.articulo || '',
                                            tipo_motivo: j.tipo_motivo || '',
                                            partidos_sancion: j.partidos_sancion || '0',
                                            cod_licencia: j.cod_licencia || ''
                                        });
                                    }
                                });
                            }
                            
                            // Equipos sancionados
                            if (grupo.equipos_sancionados && Array.isArray(grupo.equipos_sancionados)) {
                                grupo.equipos_sancionados.forEach(eq => {
                                    // Verificación defensiva adicional - solo suspensiones
                                    const tipoMotivo = (eq.tipo_motivo || '').toLowerCase();
                                    if ((tipoMotivo.includes('suspensión') || tipoMotivo.includes('suspension')) &&
                                        !tipoMotivo.includes('amonestación') && !tipoMotivo.includes('amonestacion')) {
                                        todasLasFilas.push({
                                            tipo: 'equipo',
                                            foto: eq.escudo || '',
                                            nombre: eq.equipo || '',
                                            equipo: '-',
                                            tipo_licencia: 'Equipo',
                                            articulo: eq.articulo || '',
                                            tipo_motivo: eq.tipo_motivo || '',
                                            partidos_sancion: eq.partidos_sancion || '0',
                                            cod_licencia: ''
                                        });
                                    }
                                });
                            }
                        });
                    }
                });
                
                if (todasLasFilas.length === 0) {
                    ui.viewSanc.innerHTML = '<div class="no-data-message" style="display:block;">No hay suspensiones para esta fecha de comité.</div>';
                    return;
                }
                
                // Paginación
                const totalFilas = todasLasFilas.length;
                const totalPaginas = Math.ceil(totalFilas / STATE.sancionesPorPagina);
                const inicio = (STATE.sancionesPagina - 1) * STATE.sancionesPorPagina;
                const fin = inicio + STATE.sancionesPorPagina;
                const filasPagina = todasLasFilas.slice(inicio, fin);
                
                // Renderizar tabla
                let html = '<table class="styled-table"><thead><tr>';
                html += '<th>Foto</th>';
                html += '<th>Nombre</th>';
                html += '<th>Equipo</th>';
                html += '<th>Tipo</th>';
                html += '<th>Artículo</th>';
                html += '<th>Motivo</th>';
                html += '<th>Partidos</th>';
                html += '</tr></thead><tbody>';
                
                filasPagina.forEach(fila => {
                    if (fila.tipo === 'jugador') {
                        html += '<tr class="jugador-row" style="cursor: pointer;" data-cod-licencia="' + fila.cod_licencia + '" data-nombre="' + fila.nombre.replace(/"/g, '&quot;') + '" data-equipo="' + (fila.equipo || '').replace(/"/g, '&quot;') + '" data-foto="' + (fila.foto || '') + '">';
                    } else {
                        html += '<tr>';
                    }
                    html += `<td><img loading="lazy" src="data:image/jpeg;base64,${fila.foto}" height="40" width="40" alt="Foto" onerror="this.style.display='none'"></td>`;
                    html += `<td>${fila.nombre}</td>`;
                    html += `<td>${fila.equipo}</td>`;
                    html += `<td>${fila.tipo_licencia}</td>`;
                    html += `<td>${fila.articulo}</td>`;
                    html += `<td>${fila.tipo_motivo}</td>`;
                    html += `<td>${fila.partidos_sancion}</td>`;
                    html += '</tr>';
                });
                
                html += '</tbody></table>';
                
                // Añadir controles de paginación
                if (totalPaginas > 1) {
                    html += '<div class="pagination-controls" style="display: flex; justify-content: center; align-items: center; gap: 10px; margin-top: 20px; padding: 15px;">';
                    html += `<button onclick="cambiarPaginaSanciones(${STATE.sancionesPagina - 1})" ${STATE.sancionesPagina === 1 ? 'disabled' : ''} style="padding: 8px 16px; background: #001C47; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: 700;" ${STATE.sancionesPagina === 1 ? 'style="opacity: 0.5; cursor: not-allowed;"' : ''}>← Anterior</button>`;
                    html += `<span style="color: #001C47; font-weight: 700;">Página ${STATE.sancionesPagina} de ${totalPaginas} (${totalFilas} suspensiones)</span>`;
                    html += `<button onclick="cambiarPaginaSanciones(${STATE.sancionesPagina + 1})" ${STATE.sancionesPagina === totalPaginas ? 'disabled' : ''} style="padding: 8px 16px; background: #001C47; color: white; border: none; border-radius: 5px; cursor: pointer; font-weight: 700;" ${STATE.sancionesPagina === totalPaginas ? 'style="opacity: 0.5; cursor: not-allowed;"' : ''}>Siguiente →</button>`;
                    html += '</div>';
                }
                
                ui.viewSanc.innerHTML = html;
                
                // Añadir event listeners a las filas de jugadores (solo una vez)
                document.querySelectorAll('.jugador-row').forEach(row => {
                    // Eliminar listeners previos si existen
                    const newRow = row.cloneNode(true);
                    row.parentNode.replaceChild(newRow, row);
                    
                    newRow.addEventListener('click', function(e) {
                        e.stopPropagation(); // Detener propagación
                        const codLicencia = this.dataset.codLicencia;
                        const nombre = this.dataset.nombre;
                        const equipo = this.dataset.equipo || '';
                        if (codLicencia) {
                            mostrarFichaJugador(codLicencia, nombre, equipo);
                        }
                    }, { once: false }); // No usar 'once' porque las filas se recrean
                });
                
            } else if(STATE.view === 'clasificaciones') {
                ui.viewClas.style.display='block';
                
                // Verificar caché primero
                if (CACHE.clasi[cacheKey]) {
                    ui.viewClas.innerHTML = CACHE.clasi[cacheKey];
                    return;
                }
                
                ui.viewClas.innerHTML='<p style="padding:20px;text-align:center">Cargando...</p>';
                
                // Cargar HTML optimizado desde clasificaciones_ajax.php
                try {
                    const response = await fetch(`clasificaciones_ajax.php?cod_grupo=${grp}&cod_jornada=${jor}`);
                    const htmlContent = await response.text();
                    CACHE.clasi[cacheKey] = htmlContent; // Guardar en caché
                    ui.viewClas.innerHTML = htmlContent;
                } catch (e) {
                    ui.viewClas.innerHTML=''; 
                    ui.empty.style.display='block'; 
                    ui.empty.textContent='Error al cargar clasificaciones.'; 
                }
            } else {
                ui.viewPart.style.display='grid';
                
                // Verificar caché primero
                if (CACHE.results[cacheKey]) {
                    ui.viewPart.innerHTML = CACHE.results[cacheKey];
                    return;
                }
                
                ui.viewPart.innerHTML='<p style="padding:20px;text-align:center">Cargando...</p>';
                
                const raw = await apiFetch(`resultados_debug.php?cod_grupo=${grp}&cod_jornada=${jor}`);
                const data = extraerDatos(raw);
                
                if(!data.length) { 
                    ui.viewPart.innerHTML=''; 
                    ui.empty.style.display='block'; 
                    ui.empty.textContent='No hay partidos.'; 
                    return; 
                }
                
                // Usar array para mejor rendimiento que concatenación de strings
                const cards = data.map(p => {
                    let gl=p.goles_casa??p.goles_local; 
                    let gv=p.goles_fuera??p.goles_visitante;
                    let res = (gl!=null) ? `${gl} - ${gv}` : 'VS';
                    let st = p.desc_estado_partido||p.estado||'';
                    let cls = (st==='Finalizado'||st==='Jugado')?'status-fin':(st==='Suspendido'?'status-susp':'');
                    
                    return `<div class="match-card"><div class="match-header"><span>${p.fecha||''} ${p.hora||''}</span><span class="${cls}">${st}</span></div>
                    <div class="match-body"><div class="team"><img src="${p.escudo_local||''}" height="50" width="50" alt="Escudo Local" onerror="this.style.display='none'"><br>${p.nombre_equipo_local||'Local'}</div>
                    <div class="score-box">${res}</div>
                    <div class="team"><img src="${p.escudo_visitante||''}" height="50" width="50" alt="Escudo Visitante" onerror="this.style.display='none'"><br>${p.nombre_equipo_visitante||'Visit'}</div></div></div>`;
                });
                
                const htmlContent = cards.join('');
                CACHE.results[cacheKey] = htmlContent; // Guardar en caché
                ui.viewPart.innerHTML = htmlContent;
            }
        }

        // --- LISTENERS ---
        ui.selTemp.onchange = () => loadComps(); 
        ui.selCat.onchange = filterComps; 
        ui.selComp.onchange = loadGrupos; 
        ui.selGrup.onchange = () => {
            if (STATE.view === 'sanciones') {
                loadFechasComite();
            } else {
                loadJornadas();
            }
        };
        
        document.querySelectorAll('.main-nav a').forEach(l => l.onclick = async (e) => {
            if(l.dataset.target) {
                e.preventDefault();
                
                const newView = l.dataset.target;
                
                // Si ya estamos en esa vista, no hacer nada
                if (STATE.view === newView) return;
                
                // Mostrar loading
                showLoading('Cambiando vista...');
                
                // Pequeña pausa para que se vea el loading
                await new Promise(resolve => setTimeout(resolve, 100));
                
                // Ocultar vista de club y mostrar competiciones
                ui.clubDetailContainer.style.display = 'none';
                ui.compDebugSection.style.display = 'block';
                
                document.querySelectorAll('.main-nav a').forEach(a=>a.classList.remove('active'));
                l.classList.add('active');
                
                STATE.view = newView;
                
                // Actualizar título según vista
                if (STATE.view === 'partidos') ui.title.textContent = 'Partidos y Resultados';
                else if (STATE.view === 'clasificaciones') ui.title.textContent = 'Clasificaciones';
                else if (STATE.view === 'sanciones') ui.title.textContent = 'Sanciones';
                
                // Para sanciones, cargar fechas de comité en lugar de jornadas
                if (STATE.view === 'sanciones') {
                    if (ui.selGrup.value) {
                        await loadFechasComite();
                    }
                } else {
                    // Para partidos y clasificaciones, cargar jornadas normalmente
                    if (ui.selGrup.value) {
                        await loadJornadas();
                    }
                }
                hideLoading();
            }
        });
        
        // --- LÓGICA DE BÚSQUEDA DE CLUBES (Adaptado de index - copia.php) ---
        const clubSearchInput = document.getElementById('club-search');
        const clubResultsDiv = document.getElementById('club-results');
        let searchTimeout;

        async function searchClubs(nclub) {
            if (nclub.length < 3) {
                clubResultsDiv.innerHTML = '';
                clubResultsDiv.style.display = 'none';
                return;
            }
            
            clubResultsDiv.innerHTML = '<li style="padding: 10px; color: #00CED1; text-align: center;">Buscando...</li>';
            clubResultsDiv.style.display = 'block';

            const url = `ajax_clubes.php?nclub=${encodeURIComponent(nclub)}`;
            const data = await apiFetch(url);

            if (data && data.clubes && Array.isArray(data.clubes)) {
                renderClubResults(data.clubes);
            } else {
                clubResultsDiv.innerHTML = '<li style="padding: 10px; color: #666; font-size: 14px; text-align: center;">No se encontraron clubes.</li>';
            }
        }

        function renderClubResults(clubes) {
            let validClubsHtml = '';
            
            clubes.slice(0, 10).forEach(club => { 
                const clubName = club.nombre || club.club || club.Nombre || 'Club Desconocido';
                const clubCode = club.cod_club || club.codigo_club || club.codigo || ''; 
                
                if (clubCode === '' || isNaN(parseInt(clubCode))) {
                    return;
                }

                validClubsHtml += `<li 
                    onclick="selectClub('${clubName.replace(/'/g, "\\'")}', '${clubCode}')"
                    style="padding: 12px 15px; cursor: pointer; color: #00CED1; font-weight: 500; border-bottom: 1px solid #e0e0e0; transition: all 0.2s;"
                    onmouseover="this.style.background='#e6f9fa'; this.style.color='#008B8B';" 
                    onmouseout="this.style.background='white'; this.style.color='#00CED1';">
                    ${clubName}
                </li>`;
            });

            if (validClubsHtml === '') {
                 clubResultsDiv.innerHTML = '<li style="padding: 10px; color: #666; font-size: 14px; text-align: center;">No hay coincidencias válidas.</li>';
            } else {
                 let html = '<ul style="list-style: none; margin: 0; padding: 0;">' + validClubsHtml + '</ul>';
                 clubResultsDiv.innerHTML = html;
                 clubResultsDiv.style.background = 'white';
                 clubResultsDiv.style.border = '2px solid #00CED1';
                 clubResultsDiv.style.borderRadius = '8px';
                 clubResultsDiv.style.boxShadow = '0 4px 12px rgba(0,206,209,0.2)';
            }
        }

        // FUNCIÓN DE SELECCIÓN DE CLUB (PUNTO DE ENTRADA)
        window.selectClub = function(name, code) {
            clubSearchInput.value = '';
            clubResultsDiv.innerHTML = '';
            clubResultsDiv.style.display = 'none';

            // Ocultar sección de competiciones
            ui.compDebugSection.style.display = 'none';
            
            // Mostrar contenedor de club
            ui.clubDetailContainer.style.display = 'block';
            ui.clubDetailContainer.innerHTML = '<div style="text-align:center; padding: 50px; color: #00CED1; font-weight: 700;">Cargando ficha del club...</div>';

            // Cargar ficha del club
            loadClubDetails(code, name);
        }

        async function loadClubDetails(clubCode, clubName) {
            const url = `ficha_club_ajax_v3.php?cod_club=${encodeURIComponent(clubCode)}`;

            try {
                const res = await fetch(url, {cache: 'no-cache'});
                
                if (!res.ok) {
                    throw new Error(`Error HTTP: ${res.status}`);
                }
                
                const html = await res.text();
                ui.clubDetailContainer.innerHTML = html;

                // Ejecutar scripts del contenido cargado si existen
                if(typeof window.filterTeams === 'function') {
                    window.filterTeams();
                }

                // Cambiar título
                ui.title.textContent = clubName || 'Ficha del Club';
                
            } catch (error) {
                console.error("Error al cargar la ficha del club:", error);
                ui.clubDetailContainer.innerHTML = `
                    <div class="no-data-message" style="display:block;">
                        <p>Error al cargar la ficha del club.</p>
                        <p style="font-size: 14px; color: #999;">${error.message}</p>
                    </div>
                `;
            }
        }

        // Event Listener para el campo de búsqueda con debounce
        clubSearchInput.addEventListener('input', (e) => {
            clearTimeout(searchTimeout); 
            
            const nclub = e.target.value.trim();
            
            if (nclub.length >= 3) {
                searchTimeout = setTimeout(() => {
                    searchClubs(nclub);
                }, 300); 
            } else {
                clubResultsDiv.innerHTML = '';
                clubResultsDiv.style.display = 'none';
            }
        });

        // Ocultar resultados al hacer click fuera
        document.addEventListener('click', function(event) {
            if (!clubResultsDiv.contains(event.target) && event.target !== clubSearchInput) {
                clubResultsDiv.style.display = 'none';
            }
        });

        window.addEventListener('DOMContentLoaded', () => {
            init();
            
            // --- CONTROL DEL MODAL DE JUGADOR ---
            const jugadorModal = document.getElementById('jugadorModal');
            const closeModalBtn = document.querySelector('.close-modal-jugador');
            
            if (closeModalBtn) {
                closeModalBtn.addEventListener('click', function() {
                    jugadorModal.style.display = 'none';
                    modalAbierto = false; // Liberar el flag al cerrar
                });
            }
            
            if (jugadorModal) {
                jugadorModal.addEventListener('click', function(event) {
                    if (event.target === jugadorModal) {
                        jugadorModal.style.display = 'none';
                        modalAbierto = false; // Liberar el flag al cerrar
                    }
                });
            }
        });
    </script>

    <!-- Modal de Ficha de Jugador -->
    <div id="jugadorModal" class="modal-ficha-jugador" style="display: none;">
        <div class="modal-content-jugador">
            <span class="close-modal-jugador">&times;</span>
            <div id="jugadorModalContent"></div>
        </div>
    </div>

</body>