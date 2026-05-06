/**
 * assets/js/constants.js — Constantes de jeu v2 (miroir de config/constants.php)
 * Chargé en premier — toutes les autres fichiers JS en dépendent.
 */

const CELL = 34;
const GW   = 15;
const GH   = 15;

// ── SALLES ────────────────────────────────────────────────────
const ROOMS = {
  POWER:     { id:'POWER',     name:'Salle Électrique',         icon:'⚡',  color:'rgba(200,160,0,0.45)',   border:'#ffd700', cost:7000,  desc:'Fournit 25 kW par cellule',                    requires_tech:null },
  COOLING:   { id:'COOLING',   name:'Salle de Refroidissement', icon:'❄️',  color:'rgba(0,180,180,0.38)',   border:'#00e5e5', cost:5500,  desc:'20 u. refroid./cellule — sans refroid. dégradation ×4.0 (~10 % HP/jour) et surchauffe !', requires_tech:null },
  SERVER:    { id:'SERVER',    name:'Salle Serveur',            icon:'🖥️',  color:'rgba(20,80,200,0.52)',   border:'#5599ff', cost:9000,  desc:'1 slot serveur par cellule',                    requires_tech:null },
  NETWORK:   { id:'NETWORK',   name:'Salle Réseau',             icon:'🌐',  color:'rgba(0,170,80,0.4)',     border:'#00dd77', cost:6500,  desc:'+4 %/cellule sur tous les revenus contrats (7 % avec EQUIP_1, max +80 %)', requires_tech:null },
  OFFICE:    { id:'OFFICE',    name:'Bureau',                   icon:'🏢',  color:'rgba(80,140,80,0.35)',   border:'#77cc77', cost:3500,  desc:'+4 employés/cellule — sureffectif → bonheur chute → démissions', requires_tech:null },
  LABRD:     { id:'LABRD',     name:'Laboratoire R&D',          icon:'🔬',  color:'rgba(130,30,220,0.42)',  border:'#bb88ff', cost:12000, desc:'Requis pour générer des RP — +2 RP/cellule/jour · héberge 2 Chercheurs/cellule', requires_tech:null },
  // Débloquées par recherche
  SECURITY:  { id:'SECURITY',  name:'Sécurité',                 icon:'🔒',  color:'rgba(190,20,20,0.4)',    border:'#ff6666', cost:4500,  desc:'−12 % risque de panne par cellule (cumulable)', requires_tech:'SEC_1' },
  // Débloquées par recherche
  UPS:       { id:'UPS',       name:'Salle Onduleur',           icon:'🔋',  color:'rgba(230,140,0,0.42)',   border:'#ffaa00', cost:8000,  desc:'12 %/cellule de chance de stabiliser un serveur avant panne (max 70 %)', requires_tech:'EQUIP_2' },
  HYPERCOOL: { id:'HYPERCOOL', name:'HyperRefroidissement',     icon:'🌡️', color:'rgba(0,140,210,0.42)',   border:'#00aaff', cost:18000, desc:'50 u. refroid./cellule — idéal pour racks haute densité (×2.5 vs COOLING)', requires_tech:'EQUIP_3' },
  BIOLAB:    { id:'BIOLAB',    name:'Centre de Recherche',      icon:'🧬',  color:'rgba(100,0,180,0.48)',   border:'#cc55ff', cost:25000, desc:'Génère 8 RP/cellule/jour',                       requires_tech:'TEAM_3' },
};

// ── SERVEURS ──────────────────────────────────────────────────
const SRVTYPES = {
  BASIC:      { id:'BASIC',      name:'Serveur Basique',     cost:1800,   cap:10,   pwr:5,   maint:1.5,  color:'#1a2d1a', border:'#3fb950', requires_tech:null },
  STANDARD:   { id:'STANDARD',   name:'Serveur Standard',    cost:5500,   cap:30,   pwr:12,  maint:4.0,  color:'#1a253d', border:'#58a6ff', requires_tech:null },
  // Débloqués par recherche
  HPC:        { id:'HPC',        name:'Serveur HPC',         cost:14000,  cap:100,  pwr:38,  maint:11.0, color:'#2d1a3d', border:'#cc88ff', requires_tech:'HW_1' },
  ENTERPRISE: { id:'ENTERPRISE', name:'Serveur Entreprise',  cost:38000,  cap:280,  pwr:75,  maint:23.0, color:'#3d1a1a', border:'#ff7040', requires_tech:'HW_2' },
  EDGE:       { id:'EDGE',       name:'Serveur Edge',        cost:800,    cap:20,   pwr:2,   maint:0.5,  color:'#1a2a1a', border:'#44ff88', requires_tech:'SW_2' },
  QUANTUM:    { id:'QUANTUM',    name:'Serveur Quantique',   cost:180000, cap:1000, pwr:220, maint:80.0, color:'#200d35', border:'#ee44ff', requires_tech:'HW_3' },
};

// ── EMPLOYÉS ──────────────────────────────────────────────────
const EMPTYPES = {
  // Disponibles dès le départ
  TECHNICIAN: { id:'TECHNICIAN', name:'Technicien',          icon:'🔧', color:'#3fb950', salary:140, desc:'Maintient 6 serveurs/jour',                   maxServ:6, requires_tech:null },
  SECURITY:   { id:'SECURITY',   name:'Agent Sécu.',         icon:'🛡️', color:'#f85149', salary:110, desc:'Réduit les pannes (-30%)',                   maxServ:0, requires_tech:null },
  // Débloqués par recherche
  RESEARCHER: { id:'RESEARCHER', name:'Chercheur',           icon:'🔬', color:'#a78bfa', salary:320, desc:'Génère 4 RP/jour',                            maxServ:0, requires_tech:null },
  NETADMIN:   { id:'NETADMIN',   name:'Admin Réseau',        icon:'🌐', color:'#58a6ff', salary:230, desc:'+15% revenus réseau',                         maxServ:0, requires_tech:'EQUIP_1' },
  MANAGER:    { id:'MANAGER',    name:'Manager',             icon:'👔', color:'#d29922', salary:380, desc:'+10% efficacité générale',                    maxServ:0, requires_tech:'TEAM_1' },
  SYSARCHI:   { id:'SYSARCHI',   name:'Architecte Système',  icon:'📐', color:'#fb923c', salary:550, desc:'+8% revenus contrats par architecte',         maxServ:0, requires_tech:'TEAM_1' },
  DEVOPS:     { id:'DEVOPS',     name:'Ingénieur DevOps',    icon:'⚙️', color:'#4ade80', salary:420, desc:'Réduit dégradation serveurs -20%/ingénieur',  maxServ:0, requires_tech:'TEAM_2' },
  DATASCI:    { id:'DATASCI',    name:'Data Scientist',      icon:'📊', color:'#22d3ee', salary:480, desc:'Génère 15 RP/jour (×3.75 vs chercheur)',       maxServ:0, requires_tech:'SW_2' },
};

// ── ARBRE TECHNOLOGIQUE ───────────────────────────────────────
const TECHS = {
  // INFRA
  INFRA_1: { id:'INFRA_1', branch:'INFRA', tier:1, requires:null,         name:'Efficience Électrique',  icon:'⚡',  cost:50,  money_cost:5000,  desc:'Les salles électriques produisent +25% de puissance.',                          effect:'31 kW/cellule au lieu de 25.',                   unlocks:[] },
  INFRA_2: { id:'INFRA_2', branch:'INFRA', tier:2, requires:['INFRA_1'],  name:'Refroidissement Avancé', icon:'❄️',  cost:130, money_cost:13000, desc:'Dégradation des serveurs réduite de 40%.',                                      effect:'Serveurs durent bien plus longtemps.',            unlocks:[] },
  INFRA_3: { id:'INFRA_3', branch:'INFRA', tier:3, requires:['INFRA_2'],  name:'Énergie Verte',          icon:'🌿',  cost:290, money_cost:29000, desc:'+50% puissance électrique supplémentaire. Débloque la Salle UPS.',             effect:'Total: +75% kW/cellule.',                        unlocks:[] },
  // HW
  HW_1:    { id:'HW_1',    branch:'HW',    tier:1, requires:null,         name:'Optimisation SSD',       icon:'💽',  cost:60,  money_cost:6000,  desc:'Capacité de tous les serveurs +20%. Débloque le Serveur HPC.',                  effect:'Basique: 12 UC, Standard: 36 UC. Débloque: Serveur HPC.', unlocks:['server:HPC'] },
  HW_2:    { id:'HW_2',    branch:'HW',    tier:2, requires:['HW_1'],     name:'Accélérateurs GPU',      icon:'🎮',  cost:160, money_cost:16000, desc:'+30% capacité supplémentaire (cumulé +50%). Débloque le Serveur Entreprise.',    effect:'HPC: 150 UC. Débloque: Serveur Entreprise.',     unlocks:['server:ENTERPRISE'] },
  HW_3:    { id:'HW_3',    branch:'HW',    tier:3, requires:['HW_2'],     name:'Architecture Quantique', icon:'⚛️',  cost:380, money_cost:38000, desc:'Capacité de tous les serveurs ×2! Débloque le Serveur Quantique.',              effect:'Multiplicateur ×2. Débloque: Serveur Quantique.', unlocks:['server:QUANTUM'] },
  // SW
  SW_1:    { id:'SW_1',    branch:'SW',    tier:1, requires:null,         name:'Monitoring Automatique', icon:'📊',  cost:70,  money_cost:7000,  desc:'Risque de panne réduit de 45%. Serveurs plus stables et fiables.',               effect:'Serveurs bien plus stables.',                     unlocks:[] },
  SW_2:    { id:'SW_2',    branch:'SW',    tier:2, requires:['SW_1'],     name:'Optimisation IA',        icon:'🤖',  cost:190, money_cost:19000, desc:'Techniciens maintiennent 10 serveurs. Débloque le Data Scientist et le Serveur Edge.', effect:'Débloque: Data Scientist, Serveur Edge.',        unlocks:['employee:DATASCI','server:EDGE'] },
  SW_3:    { id:'SW_3',    branch:'SW',    tier:3, requires:['SW_2'],     name:'Plateforme ML',          icon:'🧠',  cost:430, money_cost:43000, desc:'Revenus contrats +35%. Débloque les contrats Tier 4.',                          effect:'+35% revenus. Accès Hyperscale/IA.',             unlocks:[] },
  // SEC
  SEC_1:   { id:'SEC_1',   branch:'SEC',   tier:1, requires:null,         name:'Pare-feu Avancé',        icon:'🔥',  cost:55,  money_cost:5500,  desc:"Risque de panne réduit -30%. Débloque la Salle Sécurité et l'Agent Sécu. avancé.", effect:'Combiné monitoring: quasi-immunité. Débloque: Salle Sécurité.', unlocks:['room:SECURITY'] },
  SEC_2:   { id:'SEC_2',   branch:'SEC',   tier:2, requires:['SEC_1'],    name:'Redondance N+1',         icon:'🔄',  cost:150, money_cost:15000, desc:'Serveurs en panne conservent 35% de leur capacité.',                            effect:'Panne partielle ≠ perte totale.',                unlocks:[] },
  SEC_3:   { id:'SEC_3',   branch:'SEC',   tier:3, requires:['SEC_2'],    name:'Auto-réparation',        icon:'🛡️',  cost:320, money_cost:32000, desc:'Serveurs se réparent seuls même sans technicien.',                              effect:'Plus jamais de panne permanente.',               unlocks:[] },
  // EQUIP
  EQUIP_1: { id:'EQUIP_1', branch:'EQUIP', tier:1, requires:null,         name:'Câblage Structuré',      icon:'🔌',  cost:80,  money_cost:8000,  desc:'Les Salles Réseau donnent +7 %/cellule au lieu de +4 %/cellule. Débloque l\'Admin Réseau.',     effect:'Bonus réseau: 7 %/cellule. Débloque: Admin Réseau.',     unlocks:['employee:NETADMIN'] },
  EQUIP_2: { id:'EQUIP_2', branch:'EQUIP', tier:2, requires:['EQUIP_1'],  name:'Onduleur Smart',         icon:'🔋',  cost:200, money_cost:20000, desc:'Débloque la Salle Onduleur (UPS). Serveurs -50% de dégradation en cas de surcharge.', effect:'Débloque: Salle Onduleur (UPS).',                unlocks:['room:UPS'] },
  EQUIP_3: { id:'EQUIP_3', branch:'EQUIP', tier:3, requires:['EQUIP_2'],  name:'Climatisation N+2',      icon:'🌡️', cost:400, money_cost:40000, desc:'Débloque la Salle HyperRefroidissement (50 refr./cellule).',                    effect:'Débloque: HyperRefroidissement.',                unlocks:['room:HYPERCOOL'] },
  // TEAM
  TEAM_1:  { id:'TEAM_1',  branch:'TEAM',  tier:1, requires:null,         name:'Formation Continue',     icon:'🎓',  cost:100, money_cost:10000, desc:"Techniciens maintiennent +2 serveurs supplémentaires. Débloque le Manager et l'Architecte Système.", effect:'Débloque: Manager + Architecte Système.',        unlocks:['employee:MANAGER','employee:SYSARCHI'] },
  TEAM_2:  { id:'TEAM_2',  branch:'TEAM',  tier:2, requires:['TEAM_1'],   name:'Certification Cloud',    icon:'☁️',  cost:250, money_cost:25000, desc:"Dégradation serveurs -20%. Débloque l'Ingénieur DevOps.",                        effect:'Débloque: Ingénieur DevOps.',                    unlocks:['employee:DEVOPS'] },
  TEAM_3:  { id:'TEAM_3',  branch:'TEAM',  tier:3, requires:['TEAM_2'],   name:'Culture Innovation',     icon:'🚀',  cost:550, money_cost:55000, desc:'Chercheurs génèrent +50% RP. Débloque le Centre de Recherche et le Data Scientist.', effect:'Débloque: Centre de Recherche (BIOLAB).',        unlocks:['room:BIOLAB'] },
};

// ── BRANCHES ──────────────────────────────────────────────────
const TECH_BRANCHES = {
  INFRA: { name:'Infrastructure', icon:'⚡',  color:'#e6c000', desc:'Puissance électrique & physical layer' },
  HW:    { name:'Matériel',       icon:'💾',  color:'#58a6ff', desc:'Capacité et types de serveurs' },
  SW:    { name:'Logiciel & IA',  icon:'🤖',  color:'#3fb950', desc:'Logiciel, monitoring et intelligence' },
  SEC:   { name:'Sécurité',       icon:'🛡️',  color:'#f85149', desc:'Résilience et protection' },
  EQUIP: { name:'Équipements',    icon:'🔌',  color:'#fb923c', desc:"Nouvelles pièces d'infrastructure" },
  TEAM:  { name:'Équipes',        icon:'👥',  color:'#22d3ee', desc:'Spécialisations et nouvelles recrues' },
};

// ── MALUS VERSUS ──────────────────────────────────────────────
// cost        = coût de base par utilisation (le coût réel est dynamique selon l'argent)
// unlock_cost = prix d'achat unique pour débloquer (0 = toujours disponible)
// cooldown    = secondes réelles avant réutilisation
const MALUS_TYPES = {
  VIRUS:     { name:'Virus',         icon:'🦠', cost:4000,  unlock_cost:0,     cooldown:60,  desc:'Endommage tous les serveurs adverses (−30 santé chacun)' },
  POWER_CUT: { name:'Coupure élec.', icon:'⚡', cost:6000,  unlock_cost:0,     cooldown:120, desc:'Serveurs adverses hors ligne 1 jour · −8 réputation' },
  STRIKE:    { name:'Grève',         icon:'✊', cost:5000,  unlock_cost:0,     cooldown:90,  desc:"Salaires doublés + 3 employés quittent chez l'adversaire" },
  SMEAR:     { name:'Diffamation',   icon:'📰', cost:7000,  unlock_cost:15000, cooldown:90,  desc:'−20 réputation adverse + clients à risque' },
  TAX_AUDIT: { name:'Audit fiscal',  icon:'🏛️', cost:9000,  unlock_cost:20000, cooldown:120, desc:"L'adversaire perd 20% de son solde bancaire" },
  DDOS:      { name:'DDoS',          icon:'💻', cost:12000, unlock_cost:35000, cooldown:100, desc:'5 clients adverses déstabilisés · −5 réputation' },
  HEADHUNT:  { name:'Débauchage',    icon:'🎯', cost:16000, unlock_cost:55000, cooldown:150, desc:"Vole le meilleur employé de l'adversaire" },
  SABOTAGE:  { name:'Sabotage R&D',  icon:'🔧', cost:20000, unlock_cost:80000, cooldown:130, desc:'−100 RP de recherche chez l\'adversaire' },
};

// ── TIERS CLIENTS ─────────────────────────────────────────────
const CLIENT_TIERS = {
  SMALL:      { label:'Petite Ent.',  color:'#2ecc71', bg:'rgba(46,204,113,0.12)',  border:'rgba(46,204,113,0.3)',  minRep:0,  icon:'🏪' },
  MEDIUM:     { label:'Moyenne Ent.', color:'#f39c12', bg:'rgba(243,156,18,0.12)',  border:'rgba(243,156,18,0.3)',  minRep:30, icon:'🏢' },
  LARGE:      { label:'Grand Compte', color:'#e67e22', bg:'rgba(230,126,34,0.12)',  border:'rgba(230,126,34,0.3)',  minRep:55, icon:'🏛️' },
  HYPERSCALE: { label:'Hyperscale',   color:'#9b59b6', bg:'rgba(155,89,182,0.12)',  border:'rgba(155,89,182,0.3)',  minRep:75, icon:'🌐' },
};
