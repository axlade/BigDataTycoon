/**
 * assets/js/game.js — Boucle principale, canvas, inputs
 * Dépend de: constants.js, api.js, ui.js (chargés avant)
 */

// ── État global de la partie ──────────────────────────────────
const G = {
  // Champs synchronisés avec le serveur
  id: null, money: 100000, day: 1, time: 0, rp: 0,
  total_rev: 0, total_exp: 0, cam_x: 0, cam_y: 0,
  reputation: 50,
  rooms: [], servers: [], employees: [],
  contracts: [], available: [],
  clients: [], client_offers: [],
  loans: [], researched: {}, stats: {},
  active_research: null, rp_per_day: 2,
  // Champs client-only
  speed: 1, paused: false,
  mode: 'select', buildRoom: null, buildSrv: null,
  drag0: null, dragN: null, selRoom: null,
  activeTab: 'build',
  empAnims: {},      // { emp_id: { tx, ty, mt } }
  tickPending: false,
  // Modes avancés
  movingRoom: null,  // { id, cells } — salle en cours de déplacement
  editCells:  null,  // { roomId, original, current, dragMode: null|'add'|'remove' }
  hoverCell:  null,  // { x, y } — cellule survolée
};

// ── Canvas helpers ────────────────────────────────────────────
const cvs = () => document.getElementById('gameCanvas');
const ctx = () => cvs().getContext('2d');

function gridOffset() {
  const cv = cvs();
  return {
    x: Math.floor(Math.max(0, (cv.offsetWidth  - GW * CELL) / 2)),
    y: Math.floor(Math.max(0, (cv.offsetHeight - GH * CELL) / 2 - 50)),
  };
}

// ── Helpers cellules ──────────────────────────────────────────

/** Retourne [[x,y],...] pour une salle (cells JSON ou rectangle). */
function roomCells(room) {
  if (room.cells && room.cells.length) return room.cells.map(c => [c[0], c[1]]);
  const arr = [];
  for (let cy = room.y; cy < room.y + room.h; cy++)
    for (let cx = room.x; cx < room.x + room.w; cx++)
      arr.push([cx, cy]);
  return arr;
}

/** Génère les cellules d'un rectangle. */
function rectCells(x, y, w, h) {
  const arr = [];
  for (let cy = y; cy < y + h; cy++)
    for (let cx = x; cx < x + w; cx++)
      arr.push([cx, cy]);
  return arr;
}

/** Vérifie localement si des cellules sont placables (excluant optionnellement une salle). */
function canPlaceLocal(cells, excludeId = -1) {
  if (cells.some(([x, y]) => x < 0 || y < 0 || x >= GW || y >= GH)) return false;
  const occupied = new Set();
  G.rooms.filter(r => r.id !== excludeId).forEach(r => {
    roomCells(r).forEach(([x, y]) => occupied.add(`${x},${y}`));
  });
  return !cells.some(([x, y]) => occupied.has(`${x},${y}`));
}

/** Vérifie si (x,y) est adjacent (bord partagé) à au moins une cellule du tableau. */
function isAdjacentToCells(x, y, cells) {
  const set = new Set(cells.map(([cx, cy]) => `${cx},${cy}`));
  return set.has(`${x-1},${y}`) || set.has(`${x+1},${y}`) ||
         set.has(`${x},${y-1}`) || set.has(`${x},${y+1}`);
}

// ── Boucle principale ─────────────────────────────────────────
let lastTs = 0;
function loop(ts) {
  const dt = Math.min((ts - lastTs) / 1000, 0.12);
  lastTs   = ts;

  if (!G.paused) {
    G.time += dt * 2 * G.speed;      // 12 secondes réelles = 1 jour de jeu à x1
    if (G.time >= 24) {
      G.time -= 24;
      if (!G.tickPending) {
        G.tickPending = true;
        API.tick(G.time).then(resp => {
          if (resp.events) {
            resp.events.forEach(ev => {
              if (ev.type === 'attack_alert') {
                notifyAttack(ev);
              } else if (ev.msg) {
                notify(ev.msg, ev.type);
              }
            });
          }
          if (resp.state)  applyState(resp.state);
          G.tickPending = false;
        }).catch(() => { G.tickPending = false; });
      }
    }
    updateEmpAnims(dt);
  }

  draw();
  requestAnimationFrame(loop);
}

// ── Animations des employés ───────────────────────────────────
function updateEmpAnims(dt) {
  G.employees.forEach(emp => {
    const anim = G.empAnims[emp.id];
    if (!anim) return;
    const dx   = anim.tx - emp.x;
    const dy   = anim.ty - emp.y;
    const dist = Math.sqrt(dx * dx + dy * dy);
    const spd  = 1.8 * G.speed;
    if (dist > 0.08) {
      emp.x += (dx / dist) * spd * dt;
      emp.y += (dy / dist) * spd * dt;
    } else {
      anim.mt -= dt * G.speed;
      if (anim.mt <= 0) {
        anim.mt = 1.5 + Math.random() * 3;
        const cands = (() => {
          if (emp.type === 'TECHNICIAN') { const r = G.rooms.filter(r => r.type === 'SERVER'); return r.length ? r : G.rooms; }
          if (emp.type === 'NETADMIN')   { const r = G.rooms.filter(r => r.type === 'NETWORK' || r.type === 'SERVER'); return r.length ? r : G.rooms; }
          if (emp.type === 'RESEARCHER') { const r = G.rooms.filter(r => r.type === 'LABRD'); return r.length ? r : G.rooms; }
          return G.rooms;
        })();
        if (cands.length > 0) {
          const r    = cands[Math.floor(Math.random() * cands.length)];
          const rc   = roomCells(r);
          const cell = rc[Math.floor(Math.random() * rc.length)];
          anim.tx = cell[0] + 0.2 + Math.random() * 0.6;
          anim.ty = cell[1] + 0.2 + Math.random() * 0.6;
        }
      }
    }
  });
}

// ── Rendu ─────────────────────────────────────────────────────
function draw() {
  const c  = ctx();
  const cv = cvs();
  cv.width  = cv.offsetWidth;
  cv.height = cv.offsetHeight;
  c.clearRect(0, 0, cv.width, cv.height);

  const off = gridOffset();
  c.save();
  c.translate(off.x, off.y);
  drawGrid(c);
  drawRooms(c);
  drawServers(c);
  drawEmployees(c);
  drawBuildPreview(c);
  drawMovePreview(c);
  drawEditPreview(c);
  c.restore();

  // Horloge flottante
  const _h  = Math.floor(G.time);
  const _mn = Math.floor((G.time % 1) * 60);
  const timeStr = `${String(_h).padStart(2,'0')}:${String(_mn).padStart(2,'0')}`;
  const W = 158, H = 54, R = 14;
  const wx = cv.width  - W - 16;
  const wy = cv.height - H - 16;

  c.save();
  // Ombre
  c.shadowColor = 'rgba(30,80,180,0.18)';
  c.shadowBlur  = 16;
  c.shadowOffsetY = 4;
  // Fond
  c.beginPath();
  c.moveTo(wx+R, wy); c.lineTo(wx+W-R, wy);
  c.arcTo(wx+W, wy,   wx+W, wy+R,   R);
  c.lineTo(wx+W, wy+H-R);
  c.arcTo(wx+W, wy+H, wx+W-R, wy+H, R);
  c.lineTo(wx+R, wy+H);
  c.arcTo(wx, wy+H,   wx, wy+H-R,   R);
  c.lineTo(wx, wy+R);
  c.arcTo(wx, wy,     wx+R, wy,     R);
  c.closePath();
  c.fillStyle = 'rgba(247,251,255,0.94)';
  c.fill();
  c.shadowColor = 'transparent';
  c.strokeStyle = 'rgba(180,210,248,0.75)';
  c.lineWidth = 1.5;
  c.stroke();

  // Séparateur vertical
  const sx = wx + W * 0.5;
  c.beginPath();
  c.moveTo(sx, wy + 12); c.lineTo(sx, wy + H - 12);
  c.strokeStyle = 'rgba(180,210,248,0.55)';
  c.lineWidth = 1;
  c.stroke();

  // Gauche : JOUR + numéro
  c.textAlign = 'center';
  c.fillStyle = '#4a7fa5';
  c.font = '700 7px Oxanium,monospace';
  c.fillText('JOUR', wx + W * 0.25, wy + 17);
  c.fillStyle = '#1a2d42';
  c.font = '900 20px Oxanium,monospace';
  c.fillText(String(G.day), wx + W * 0.25, wy + H - 11);

  // Droite : heure
  c.fillStyle = '#4a7fa5';
  c.font = '700 7px Oxanium,monospace';
  c.fillText('TEMPS', wx + W * 0.75, wy + 17);
  c.fillStyle = '#2f80ed';
  c.font = '700 15px Oxanium,monospace';
  c.fillText(timeStr, wx + W * 0.75, wy + H - 12);

  c.restore();
}

function drawGrid(c) {
  c.strokeStyle = 'rgba(255,255,255,0.22)';
  c.lineWidth = 1;
  for (let x = 0; x <= GW; x++) { c.beginPath(); c.moveTo(x*CELL,0); c.lineTo(x*CELL,GH*CELL); c.stroke(); }
  for (let y = 0; y <= GH; y++) { c.beginPath(); c.moveTo(0,y*CELL); c.lineTo(GW*CELL,y*CELL); c.stroke(); }
  c.strokeStyle = 'rgba(255,255,255,0.4)'; c.lineWidth = 2;
  c.strokeRect(0, 0, GW*CELL, GH*CELL);
}

// ── Rendu des salles ──────────────────────────────────────────

function drawRooms(c) {
  G.rooms.forEach(room => {
    // Salle déplacée : dessinée comme fantôme dans drawMovePreview
    if (G.movingRoom && G.movingRoom.id === room.id) return;
    // Salle éditée : dessinée dans drawEditPreview
    if (G.editCells && G.editCells.roomId === room.id) return;

    const rt    = ROOMS[room.type];
    const cells = roomCells(room);
    _drawRoomShape(c, cells, rt.color, G.selRoom === room.id ? '#ffffff' : rt.border, G.selRoom === room.id ? 3 : 2);
    _drawRoomLabel(c, room, cells, rt);
  });
}

/** Remplit et borde un ensemble de cellules avec bordure extérieure uniquement. */
function _drawRoomShape(c, cells, fillColor, strokeColor, lineWidth) {
  const cellSet = new Set(cells.map(([x, y]) => `${x},${y}`));

  c.fillStyle = fillColor;
  cells.forEach(([x, y]) => {
    c.fillRect(x*CELL+1, y*CELL+1, CELL-2, CELL-2);
  });

  c.strokeStyle = strokeColor;
  c.lineWidth   = lineWidth;
  c.setLineDash([]);
  cells.forEach(([x, y]) => {
    const px = x*CELL, py = y*CELL;
    c.beginPath();
    if (!cellSet.has(`${x},${y-1}`)) { c.moveTo(px+1,      py+1);      c.lineTo(px+CELL-1, py+1);      }
    if (!cellSet.has(`${x},${y+1}`)) { c.moveTo(px+1,      py+CELL-1); c.lineTo(px+CELL-1, py+CELL-1); }
    if (!cellSet.has(`${x-1},${y}`)) { c.moveTo(px+1,      py+1);      c.lineTo(px+1,      py+CELL-1); }
    if (!cellSet.has(`${x+1},${y}`)) { c.moveTo(px+CELL-1, py+1);      c.lineTo(px+CELL-1, py+CELL-1); }
    c.stroke();
  });
}

function _drawRoomLabel(c, room, cells, rt) {
  // Bounding-box centre pour le label
  const cx  = (room.x + room.w / 2) * CELL;
  const top = room.y * CELL;

  c.fillStyle = 'rgba(0,0,0,0.48)';
  c.fillRect(room.x*CELL+2, top+2, room.w*CELL-4, 18);
  c.fillStyle   = rt.border;
  c.font        = 'bold 11px Oxanium,monospace';
  c.textAlign   = 'center';
  c.fillText(rt.icon + ' ' + rt.name, cx, top + 14);

  const cnt = cells.length;
  c.font = '9px monospace';
  if (room.type === 'POWER') {
    c.fillStyle = '#ffd700'; c.fillText(cnt * 25 + ' kW', cx, top + 26);
  } else if (room.type === 'SERVER') {
    c.fillStyle = '#5599ff'; c.fillText(room.servers.length + '/' + cnt + ' slots', cx, top + 26);
  } else if (room.type === 'COOLING') {
    c.fillStyle = '#00e5e5'; c.fillText(cnt * 20 + ' refr.', cx, top + 26);
  } else if (room.type === 'LABRD') {
    c.fillStyle = '#bb88ff'; c.fillText(cnt * 3 + ' RP/j', cx, top + 26);
  } else if (room.type === 'BIOLAB') {
    c.fillStyle = '#cc55ff'; c.fillText(cnt * 8 + ' RP/j', cx, top + 26);
  }
}

// ── Rendu des serveurs ────────────────────────────────────────

function drawServers(c) {
  G.rooms.filter(r => r.type === 'SERVER').forEach(room => {
    const cells = roomCells(room);
    for (let i = 0; i < room.servers.length; i++) {
      if (i >= cells.length) break;
      const sv = G.servers.find(s => s.id === room.servers[i]);
      if (!sv) continue;
      const st       = SRVTYPES[sv.type];
      const [cx, cy] = cells[i];
      const sx       = cx*CELL + 4, sy = cy*CELL + 18;
      const sw       = CELL-8,      sh  = CELL-22;
      c.fillStyle   = sv.active ? st.color : '#200a0a';
      c.fillRect(sx, sy, sw, sh);
      c.strokeStyle = sv.active ? st.border : '#553333';
      c.lineWidth   = 1;
      c.strokeRect(sx, sy, sw, sh);
      const hc = sv.health > 60 ? '#2ecc71' : sv.health > 30 ? '#f39c12' : '#e74c3c';
      c.fillStyle = '#111'; c.fillRect(sx+2, sy+sh-4, sw-4, 3);
      c.fillStyle = hc;    c.fillRect(sx+2, sy+sh-4, (sw-4)*sv.health/100, 3);
      if (sv.active) { c.fillStyle = '#2ecc71'; c.beginPath(); c.arc(sx+sw-4, sy+4, 2.5, 0, Math.PI*2); c.fill(); }
      c.fillStyle = sv.active ? st.border : '#553333';
      c.font = 'bold 9px monospace'; c.textAlign = 'center';
      c.fillText(sv.type[0], sx+sw/2, sy+sh/2+3);
    }
  });
}

// ── Rendu des employés ────────────────────────────────────────

function drawEmployees(c) {
  G.employees.forEach(emp => {
    const et = EMPTYPES[emp.type];
    const ex = emp.x * CELL + CELL/2;
    const ey = emp.y * CELL + CELL/2;
    c.fillStyle = 'rgba(0,0,0,0.25)';
    c.beginPath(); c.ellipse(ex, ey+7, 5, 2.5, 0, 0, Math.PI*2); c.fill();
    c.fillStyle = et.color;
    c.beginPath(); c.arc(ex, ey, 7, 0, Math.PI*2); c.fill();
    c.strokeStyle = 'rgba(255,255,255,0.8)'; c.lineWidth = 1.5; c.stroke();
    c.font = '7px sans-serif'; c.textAlign = 'center'; c.fillStyle = '#fff';
    c.fillText(et.icon, ex, ey+3);
  });
}

// ── Prévisualisation construction ─────────────────────────────

function drawBuildPreview(c) {
  if (G.mode !== 'build' || !G.drag0 || !G.dragN) return;
  const x1 = Math.min(G.drag0.x, G.dragN.x), y1 = Math.min(G.drag0.y, G.dragN.y);
  const x2 = Math.max(G.drag0.x, G.dragN.x), y2 = Math.max(G.drag0.y, G.dragN.y);
  const w = x2-x1+1, h = y2-y1+1;
  const rt = ROOMS[G.buildRoom];
  if (!rt) return;
  const cost  = rt.cost + w*h*450;
  const cells = rectCells(x1, y1, w, h);
  const valid = canPlaceLocal(cells);

  c.fillStyle = valid ? 'rgba(47,128,237,0.2)' : 'rgba(231,76,60,0.2)';
  c.fillRect(x1*CELL, y1*CELL, w*CELL, h*CELL);
  c.strokeStyle = valid ? '#2f80ed' : '#e74c3c';
  c.lineWidth = 2; c.setLineDash([5,5]);
  c.strokeRect(x1*CELL, y1*CELL, w*CELL, h*CELL);
  c.setLineDash([]);
  c.fillStyle = 'rgba(0,0,0,0.55)';
  c.fillRect(x1*CELL, (y1+h/2)*CELL-18, w*CELL, 32);
  c.fillStyle = valid ? '#2f80ed' : '#e74c3c';
  c.font = 'bold 12px Oxanium,monospace'; c.textAlign = 'center';
  c.fillText(rt.name + '  ' + fmt(cost), (x1+w/2)*CELL, (y1+h/2)*CELL-4);
  c.fillText(w + 'x' + h + ' cellules', (x1+w/2)*CELL, (y1+h/2)*CELL+12);
}

// ── Prévisualisation déplacement ──────────────────────────────

function drawMovePreview(c) {
  if (G.mode !== 'move_room' || !G.movingRoom || !G.hoverCell) return;
  const { id, cells } = G.movingRoom;
  const room = G.rooms.find(r => r.id === id);
  if (!room) return;
  const rt = ROOMS[room.type];

  // Calculer le décalage : coin haut-gauche de la bbox → hoverCell
  const xs   = cells.map(([x]) => x);
  const ys   = cells.map(([, y]) => y);
  const minX = Math.min(...xs), minY = Math.min(...ys);
  const dx   = G.hoverCell.x - minX;
  const dy   = G.hoverCell.y - minY;
  const newCells = cells.map(([x, y]) => [x+dx, y+dy]);
  const valid = canPlaceLocal(newCells, id);

  c.globalAlpha = 0.6;
  _drawRoomShape(c, newCells, rt.color, valid ? rt.border : '#e74c3c', 2);
  c.globalAlpha = 1.0;

  if (!valid) {
    c.fillStyle = 'rgba(231,76,60,0.2)';
    newCells.forEach(([x, y]) => c.fillRect(x*CELL, y*CELL, CELL, CELL));
  }

  // Curseur d'indication
  c.fillStyle = valid ? 'rgba(47,200,150,0.18)' : 'rgba(231,76,60,0.18)';
  c.strokeStyle = valid ? '#2ecc71' : '#e74c3c';
  c.lineWidth = 1; c.setLineDash([4, 4]);
  c.strokeRect(G.hoverCell.x*CELL, G.hoverCell.y*CELL, CELL, CELL);
  c.setLineDash([]);
}

// ── Prévisualisation édition de forme ─────────────────────────

function drawEditPreview(c) {
  if (G.mode !== 'edit_cells' || !G.editCells) return;
  const { roomId, current } = G.editCells;
  const room = G.rooms.find(r => r.id === roomId);
  if (!room) return;
  const rt = ROOMS[room.type];

  // Salle avec bord sélectionné
  _drawRoomShape(c, current, rt.color, '#ffffff', 2);

  // Bounding box pour le label
  const xs   = current.map(([x]) => x);
  const ys   = current.map(([, y]) => y);
  const fake = { ...room, x: Math.min(...xs), y: Math.min(...ys), w: Math.max(...xs)-Math.min(...xs)+1, h: Math.max(...ys)-Math.min(...ys)+1 };
  _drawRoomLabel(c, fake, current, rt);

  // Surlignage de la cellule survolée
  if (G.hoverCell) {
    const { x, y } = G.hoverCell;
    const key      = `${x},${y}`;
    const currentSet = new Set(current.map(([cx, cy]) => `${cx},${cy}`));
    const inRoom   = currentSet.has(key);
    const canRem   = inRoom && current.length > 1;
    const canAdd   = !inRoom && x >= 0 && y >= 0 && x < GW && y < GH
                     && isAdjacentToCells(x, y, current)
                     && canPlaceLocal([[x, y]], roomId);

    if (canRem) {
      c.fillStyle   = 'rgba(231,76,60,0.45)';
      c.fillRect(x*CELL+1, y*CELL+1, CELL-2, CELL-2);
      c.strokeStyle = '#e74c3c'; c.lineWidth = 2; c.setLineDash([]);
      c.strokeRect(x*CELL+1, y*CELL+1, CELL-2, CELL-2);
    } else if (canAdd) {
      c.fillStyle   = 'rgba(46,204,113,0.3)';
      c.fillRect(x*CELL+1, y*CELL+1, CELL-2, CELL-2);
      c.strokeStyle = '#2ecc71'; c.lineWidth = 2; c.setLineDash([4, 4]);
      c.strokeRect(x*CELL+1, y*CELL+1, CELL-2, CELL-2);
      c.setLineDash([]);
      // Afficher le coût
      c.fillStyle = '#2ecc71'; c.font = '8px Oxanium,monospace'; c.textAlign = 'center';
      c.fillText('+450$', x*CELL + CELL/2, y*CELL + CELL/2 + 3);
    }
  }

  // Grille de cellules adjacentes disponibles (lignes claires)
  const currentSet = new Set(current.map(([cx, cy]) => `${cx},${cy}`));
  current.forEach(([x, y]) => {
    [[x-1,y],[x+1,y],[x,y-1],[x,y+1]].forEach(([nx, ny]) => {
      if (nx < 0 || ny < 0 || nx >= GW || ny >= GH) return;
      if (currentSet.has(`${nx},${ny}`)) return;
      if (!canPlaceLocal([[nx, ny]], roomId)) return;
      c.fillStyle = 'rgba(46,204,113,0.08)';
      c.fillRect(nx*CELL+2, ny*CELL+2, CELL-4, CELL-4);
    });
  });
}

// ── Détection cellule sous le curseur ─────────────────────────

function s2g(e) {
  const cv  = cvs();
  const r   = cv.getBoundingClientRect();
  const off = gridOffset();
  return {
    x: Math.floor((e.clientX - r.left - off.x) / CELL),
    y: Math.floor((e.clientY - r.top  - off.y) / CELL),
  };
}

function gridAt(x, y) {
  if (x < 0 || y < 0 || x >= GW || y >= GH) return null;
  const room = G.rooms.find(r => {
    // Pré-filtre AABB rapide
    if (x < r.x || x >= r.x+r.w || y < r.y || y >= r.y+r.h) return false;
    // Rectangle pur (sans cells personnalisées)
    if (!r.cells || !r.cells.length) return true;
    // Vérification précise
    return r.cells.some(([cx, cy]) => cx === x && cy === y);
  });
  return room ? room.id : null;
}

// ── Inputs ────────────────────────────────────────────────────

function initInput() {
  const canvas = cvs();

  canvas.addEventListener('mousedown', e => {
    if (e.button !== 0) return;
    const g = s2g(e);

    // ── Mode déplacement ──────────────────────────────────────
    if (G.mode === 'move_room' && G.movingRoom) {
      const { id, cells } = G.movingRoom;
      const xs   = cells.map(([x]) => x);
      const ys   = cells.map(([, y]) => y);
      const dx   = g.x - Math.min(...xs);
      const dy   = g.y - Math.min(...ys);
      const newCells = cells.map(([x, y]) => [x+dx, y+dy]);
      if (canPlaceLocal(newCells, id)) {
        API.moveRoom(id, newCells).then(resp => {
          if (resp.message) notify(resp.message, resp.success ? 'success' : 'error');
          if (resp.state)   applyState(resp.state);
        });
        G.movingRoom = null;
        setMode('select');
      } else {
        notify('Emplacement occupé ou hors grille!', 'error');
      }
      return;
    }

    // ── Mode édition de cellules ──────────────────────────────
    if (G.mode === 'edit_cells' && G.editCells) {
      const { x, y } = g;
      _applyEditClick(x, y);
      return;
    }

    // ── Modes standards ───────────────────────────────────────
    if (G.mode === 'build') {
      G.drag0 = g; G.dragN = g;
    } else if (G.mode === 'demolish') {
      const rid = gridAt(g.x, g.y);
      if (rid) showModal('Démolir', 'Confirmer? (40% remboursé)', () => doAction('demolish', rid));
    } else if (G.mode === 'place_server') {
      const rid = gridAt(g.x, g.y);
      if (rid) {
        API.buyServer(G.buildSrv, rid).then(resp => {
          if (resp.message) notify(resp.message, resp.success ? 'success' : 'error');
          if (resp.state)   applyState(resp.state);
        });
      }
    } else {
      const hit = gridAt(g.x, g.y);
      if (hit !== G.selRoom) {
        G.selRoom = hit;
        hit ? showRoomPopup(hit) : hideRoomPopup();
      }
    }
  });

  canvas.addEventListener('mousemove', e => {
    G.hoverCell = s2g(e);
    if (G.mode === 'build' && G.drag0) G.dragN = G.hoverCell;

    // Drag de peinture en mode édition
    if (G.mode === 'edit_cells' && G.editCells && G.editCells.dragMode && e.buttons === 1) {
      const { x, y } = G.hoverCell;
      _applyEditDrag(x, y);
    }
  });

  canvas.addEventListener('mouseup', async e => {
    if (e.button !== 0) return;
    if (G.mode === 'build' && G.drag0 && G.dragN) {
      const x1 = Math.min(G.drag0.x, G.dragN.x), y1 = Math.min(G.drag0.y, G.dragN.y);
      const x2 = Math.max(G.drag0.x, G.dragN.x), y2 = Math.max(G.drag0.y, G.dragN.y);
      const resp = await API.buildRoom(G.buildRoom, x1, y1, x2-x1+1, y2-y1+1);
      if (resp.message) notify(resp.message, resp.success ? 'success' : 'error');
      if (resp.state)   applyState(resp.state);
    }
    if (G.editCells) G.editCells.dragMode = null;
    G.drag0 = null; G.dragN = null;
  });

  canvas.addEventListener('mouseleave', () => {
    G.drag0 = null; G.dragN = null; G.hoverCell = null;
    if (G.editCells) G.editCells.dragMode = null;
  });

  canvas.addEventListener('contextmenu', e => {
    e.preventDefault();
    if (G.mode === 'move_room')  { G.movingRoom = null; setMode('select'); return; }
    if (G.mode === 'edit_cells') { cancelEditCells();   return; }
    setMode('select');
    closePanel();
  });

  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      if (G.mode === 'move_room')  { G.movingRoom = null; setMode('select'); return; }
      if (G.mode === 'edit_cells') { cancelEditCells();   return; }
      setMode('select'); closePanel();
    }
  });
}

/** Applique un clic en mode édition (ajoute ou retire une cellule). */
function _applyEditClick(x, y) {
  const { current, roomId } = G.editCells;
  const currentSet = new Set(current.map(([cx, cy]) => `${cx},${cy}`));
  const key        = `${x},${y}`;
  const inRoom     = currentSet.has(key);

  if (inRoom && current.length > 1) {
    G.editCells.current  = current.filter(([cx, cy]) => !(cx === x && cy === y));
    G.editCells.dragMode = 'remove';
    updateModeHud();
  } else if (!inRoom && x >= 0 && y >= 0 && x < GW && y < GH
             && isAdjacentToCells(x, y, current)
             && canPlaceLocal([[x, y]], roomId)) {
    G.editCells.current  = [...current, [x, y]];
    G.editCells.dragMode = 'add';
    updateModeHud();
  }
}

/** Continue un drag de peinture sans changer le mode add/remove. */
function _applyEditDrag(x, y) {
  if (!G.editCells) return;
  const { current, roomId, dragMode } = G.editCells;
  const currentSet = new Set(current.map(([cx, cy]) => `${cx},${cy}`));
  const key        = `${x},${y}`;
  const inRoom     = currentSet.has(key);

  if (dragMode === 'remove' && inRoom && current.length > 1) {
    G.editCells.current = current.filter(([cx, cy]) => !(cx === x && cy === y));
    updateModeHud();
  } else if (dragMode === 'add' && !inRoom && x >= 0 && y >= 0 && x < GW && y < GH
             && isAdjacentToCells(x, y, G.editCells.current)
             && canPlaceLocal([[x, y]], roomId)) {
    G.editCells.current = [...G.editCells.current, [x, y]];
    updateModeHud();
  }
}

// ── Contrôles de vitesse ──────────────────────────────────────
function setSpeed(s) {
  G.speed  = s;
  G.paused = s === 0;
  ['btn-pause','btn-1x','btn-2x','btn-5x'].forEach((id, i) => {
    document.getElementById(id).classList.toggle('active', [0,1,2,5][i] === s);
  });
}

// ── Initialisation ────────────────────────────────────────────
window.addEventListener('load', async () => {
  // Dimensionner le canvas dès le départ (pas uniquement au resize)
  const c0 = cvs();
  c0.width  = c0.offsetWidth  || window.innerWidth;
  c0.height = c0.offsetHeight || (window.innerHeight - 62);

  const resp = await API.getState();
  if (resp.success && resp.state) applyState(resp.state);

  initInput();
  updateTopBar();

  window.addEventListener('resize', () => {
    const c = cvs();
    c.width  = c.offsetWidth;
    c.height = c.offsetHeight;
    updateRoomPopupPos();
  });

  requestAnimationFrame(loop);
});
