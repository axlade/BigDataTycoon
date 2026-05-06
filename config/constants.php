<?php
/**
 * config/constants.php — Constantes de jeu v2
 * Source de vérité — miroir dans assets/js/constants.js
 */

define('CELL', 34);
define('GW',   15);
define('GH',   15);

// ── SALLES ────────────────────────────────────────────────────
// requires_tech → null = disponible dès le départ, sinon ID de la techno requise
const ROOMS = [
    // ── Disponibles dès le départ ────────────────────────────
    'POWER'     => ['id'=>'POWER',     'name'=>'Salle Électrique',        'icon'=>'⚡',  'color'=>'rgba(200,160,0,0.45)',   'border'=>'#ffd700', 'cost'=>7000,  'desc'=>'Fournit 25 kW par cellule',                   'requires_tech'=>null],
    'COOLING'   => ['id'=>'COOLING',   'name'=>'Salle de Refroidissement', 'icon'=>'❄️',  'color'=>'rgba(0,180,180,0.38)',  'border'=>'#00e5e5', 'cost'=>5500,  'desc'=>'20 u. refroid./cellule — sans refroid. dégradation ×4.0 (~10 % HP/jour) et surchauffe !', 'requires_tech'=>null],
    'SERVER'    => ['id'=>'SERVER',    'name'=>'Salle Serveur',            'icon'=>'🖥️',  'color'=>'rgba(20,80,200,0.52)',  'border'=>'#5599ff', 'cost'=>9000,  'desc'=>'1 slot serveur par cellule',                   'requires_tech'=>null],
    'NETWORK'   => ['id'=>'NETWORK',   'name'=>'Salle Réseau',             'icon'=>'🌐',  'color'=>'rgba(0,170,80,0.4)',    'border'=>'#00dd77', 'cost'=>6500,  'desc'=>'+4 %/cellule sur tous les revenus contrats (7 % avec EQUIP_1, max +80 %)', 'requires_tech'=>null],
    'OFFICE'    => ['id'=>'OFFICE',    'name'=>'Bureau',                   'icon'=>'🏢',  'color'=>'rgba(80,140,80,0.35)',  'border'=>'#77cc77', 'cost'=>3500,  'desc'=>'+4 employés/cellule — sureffectif → bonheur chute → démissions', 'requires_tech'=>null],
    'LABRD'     => ['id'=>'LABRD',     'name'=>'Laboratoire R&D',          'icon'=>'🔬',  'color'=>'rgba(130,30,220,0.42)', 'border'=>'#bb88ff', 'cost'=>12000, 'desc'=>'Requis pour générer des RP — +2 RP/cellule/jour · héberge 2 Chercheurs/cellule', 'requires_tech'=>null],
    // ── Débloquées par recherche ──────────────────────────────
    'SECURITY'  => ['id'=>'SECURITY',  'name'=>'Sécurité',                 'icon'=>'🔒',  'color'=>'rgba(190,20,20,0.4)',   'border'=>'#ff6666', 'cost'=>4500,  'desc'=>'−12 % risque de panne par cellule (cumulable)',  'requires_tech'=>'SEC_1'],
    // ── Débloquées par recherche ──────────────────────────────
    'UPS'       => ['id'=>'UPS',       'name'=>'Salle Onduleur',           'icon'=>'🔋',  'color'=>'rgba(230,140,0,0.42)',  'border'=>'#ffaa00', 'cost'=>8000,  'desc'=>'12 %/cellule de chance de stabiliser un serveur avant panne (max 70 %)', 'requires_tech'=>'EQUIP_2'],
    'HYPERCOOL' => ['id'=>'HYPERCOOL', 'name'=>'HyperRefroidissement',     'icon'=>'🌡️', 'color'=>'rgba(0,140,210,0.42)',  'border'=>'#00aaff', 'cost'=>18000, 'desc'=>'50 u. refroid./cellule — idéal pour racks haute densité (×2.5 vs COOLING)', 'requires_tech'=>'EQUIP_3'],
    'BIOLAB'    => ['id'=>'BIOLAB',    'name'=>'Centre de Recherche',      'icon'=>'🧬',  'color'=>'rgba(100,0,180,0.48)',  'border'=>'#cc55ff', 'cost'=>25000, 'desc'=>'Génère 8 RP/cellule/jour',                      'requires_tech'=>'TEAM_3'],
];

// ── SERVEURS ──────────────────────────────────────────────────
const SRVTYPES = [
    // ── Disponibles dès le départ ─────────────────────────────
    'BASIC'      => ['id'=>'BASIC',      'name'=>'Serveur Basique',    'cost'=>1800,  'cap'=>10,  'pwr'=>5,   'maint'=>1.5,  'color'=>'#1a2d1a', 'border'=>'#3fb950', 'requires_tech'=>null],
    'STANDARD'   => ['id'=>'STANDARD',   'name'=>'Serveur Standard',   'cost'=>5500,  'cap'=>30,  'pwr'=>12,  'maint'=>4.0,  'color'=>'#1a253d', 'border'=>'#58a6ff', 'requires_tech'=>null],
    // ── Débloqués par recherche ───────────────────────────────
    'HPC'        => ['id'=>'HPC',        'name'=>'Serveur HPC',        'cost'=>14000, 'cap'=>100, 'pwr'=>38,  'maint'=>11.0, 'color'=>'#2d1a3d', 'border'=>'#cc88ff', 'requires_tech'=>'HW_1'],
    'ENTERPRISE' => ['id'=>'ENTERPRISE', 'name'=>'Serveur Entreprise', 'cost'=>38000, 'cap'=>280, 'pwr'=>75,  'maint'=>23.0, 'color'=>'#3d1a1a', 'border'=>'#ff7040', 'requires_tech'=>'HW_2'],
    'EDGE'       => ['id'=>'EDGE',       'name'=>'Serveur Edge',       'cost'=>800,   'cap'=>20,  'pwr'=>2,   'maint'=>0.5,  'color'=>'#1a2a1a', 'border'=>'#44ff88', 'requires_tech'=>'SW_2'],
    'QUANTUM'    => ['id'=>'QUANTUM',    'name'=>'Serveur Quantique',  'cost'=>180000,'cap'=>1000,'pwr'=>220, 'maint'=>80.0, 'color'=>'#200d35', 'border'=>'#ee44ff', 'requires_tech'=>'HW_3'],
];

// ── EMPLOYÉS ──────────────────────────────────────────────────
const EMPTYPES = [
    // ── Disponibles dès le départ ─────────────────────────────
    'TECHNICIAN' => ['id'=>'TECHNICIAN', 'name'=>'Technicien',         'icon'=>'🔧', 'color'=>'#3fb950', 'salary'=>140, 'desc'=>'Maintient 6 serveurs/jour',                    'maxServ'=>6, 'requires_tech'=>null],
    'SECURITY'   => ['id'=>'SECURITY',   'name'=>'Agent Sécu.',        'icon'=>'🛡️', 'color'=>'#f85149', 'salary'=>110, 'desc'=>'Réduit les pannes (-30%)',                    'maxServ'=>0, 'requires_tech'=>null],
    // ── Débloqués par recherche ───────────────────────────────
    'RESEARCHER' => ['id'=>'RESEARCHER', 'name'=>'Chercheur',          'icon'=>'🔬', 'color'=>'#a78bfa', 'salary'=>320, 'desc'=>'Génère 4 RP/jour',                             'maxServ'=>0, 'requires_tech'=>null],
    'NETADMIN'   => ['id'=>'NETADMIN',   'name'=>'Admin Réseau',       'icon'=>'🌐', 'color'=>'#58a6ff', 'salary'=>230, 'desc'=>'+15% revenus réseau',                          'maxServ'=>0, 'requires_tech'=>'EQUIP_1'],
    'MANAGER'    => ['id'=>'MANAGER',    'name'=>'Manager',            'icon'=>'👔', 'color'=>'#d29922', 'salary'=>380, 'desc'=>'+10% efficacité générale',                     'maxServ'=>0, 'requires_tech'=>'TEAM_1'],
    'SYSARCHI'   => ['id'=>'SYSARCHI',   'name'=>'Architecte Système', 'icon'=>'📐', 'color'=>'#fb923c', 'salary'=>550, 'desc'=>'+8% revenus contrats par architecte',          'maxServ'=>0, 'requires_tech'=>'TEAM_1'],
    'DEVOPS'     => ['id'=>'DEVOPS',     'name'=>'Ingénieur DevOps',   'icon'=>'⚙️', 'color'=>'#4ade80', 'salary'=>420, 'desc'=>'Réduit dégradation serveurs -20%/ingénieur',   'maxServ'=>0, 'requires_tech'=>'TEAM_2'],
    'DATASCI'    => ['id'=>'DATASCI',    'name'=>'Data Scientist',     'icon'=>'📊', 'color'=>'#22d3ee', 'salary'=>480, 'desc'=>'Génère 15 RP/jour (×3.75 vs chercheur)',        'maxServ'=>0, 'requires_tech'=>'SW_2'],
];

// ── CONTRATS ──────────────────────────────────────────────────
const CONTRACT_POOL = [
    ['name'=>'Startup Web',      'cap'=>12,   'pay'=>280,   'dur'=>30,  'tier'=>1],
    ['name'=>'PME Commerce',     'cap'=>35,   'pay'=>640,   'dur'=>45,  'tier'=>1],
    ['name'=>'Blog Médias',      'cap'=>18,   'pay'=>350,   'dur'=>30,  'tier'=>1],
    ['name'=>'App Mobile',       'cap'=>55,   'pay'=>950,   'dur'=>60,  'tier'=>2],
    ['name'=>'Banque Régionale', 'cap'=>95,   'pay'=>1900,  'dur'=>60,  'tier'=>2],
    ['name'=>'Streaming Video',  'cap'=>140,  'pay'=>2600,  'dur'=>90,  'tier'=>2],
    ['name'=>'Plateforme SaaS',  'cap'=>190,  'pay'=>3800,  'dur'=>90,  'tier'=>3],
    ['name'=>'Grand Groupe',     'cap'=>330,  'pay'=>6500,  'dur'=>120, 'tier'=>3],
    ['name'=>'Gouvernement',     'cap'=>480,  'pay'=>11000, 'dur'=>180, 'tier'=>3],
    ['name'=>'Hyperscale Cloud', 'cap'=>900,  'pay'=>22000, 'dur'=>240, 'tier'=>4],
    ['name'=>'IA Nationale',     'cap'=>1400, 'pay'=>35000, 'dur'=>300, 'tier'=>4],
    ['name'=>'Méga Consortium',  'cap'=>700,  'pay'=>17000, 'dur'=>180, 'tier'=>4],
    ['name'=>'Réseau Spatial',   'cap'=>1100, 'pay'=>28000, 'dur'=>240, 'tier'=>4],
];

// ── ARBRE TECHNOLOGIQUE ───────────────────────────────────────
// unlocks[] → 'room:TYPE', 'server:TYPE', 'employee:TYPE'
const TECHS = [
    // ── INFRA — Infrastructure physique ───────────────────────
    'INFRA_1' => [
        'id'=>'INFRA_1','branch'=>'INFRA','tier'=>1,'requires'=>null,
        'name'=>'Efficience Électrique', 'icon'=>'⚡','cost'=>50,'money_cost'=>5000,
        'desc'=>'Les salles électriques produisent +25% de puissance.',
        'effect'=>'31 kW/cellule au lieu de 25.',
        'unlocks'=>[],
    ],
    'INFRA_2' => [
        'id'=>'INFRA_2','branch'=>'INFRA','tier'=>2,'requires'=>['INFRA_1'],
        'name'=>'Refroidissement Avancé','icon'=>'❄️','cost'=>130,'money_cost'=>13000,
        'desc'=>'Dégradation des serveurs réduite de 40%.',
        'effect'=>'Serveurs durent bien plus longtemps.',
        'unlocks'=>[],
    ],
    'INFRA_3' => [
        'id'=>'INFRA_3','branch'=>'INFRA','tier'=>3,'requires'=>['INFRA_2'],
        'name'=>'Énergie Verte','icon'=>'🌿','cost'=>290,'money_cost'=>29000,
        'desc'=>'+50% puissance électrique supplémentaire. Débloque la Salle UPS.',
        'effect'=>'Total: +75% kW/cellule.',
        'unlocks'=>[],
    ],

    // ── HW — Matériel ─────────────────────────────────────────
    'HW_1' => [
        'id'=>'HW_1','branch'=>'HW','tier'=>1,'requires'=>null,
        'name'=>'Optimisation SSD','icon'=>'💽','cost'=>60,'money_cost'=>6000,
        'desc'=>'Capacité de tous les serveurs +20%. Débloque le Serveur HPC.',
        'effect'=>'Basique: 12 UC, Standard: 36 UC. Débloque: Serveur HPC.',
        'unlocks'=>['server:HPC'],
    ],
    'HW_2' => [
        'id'=>'HW_2','branch'=>'HW','tier'=>2,'requires'=>['HW_1'],
        'name'=>'Accélérateurs GPU','icon'=>'🎮','cost'=>160,'money_cost'=>16000,
        'desc'=>'+30% capacité supplémentaire (cumulé +50%). Débloque le Serveur Entreprise.',
        'effect'=>'HPC: 150 UC. Débloque: Serveur Entreprise.',
        'unlocks'=>['server:ENTERPRISE'],
    ],
    'HW_3' => [
        'id'=>'HW_3','branch'=>'HW','tier'=>3,'requires'=>['HW_2'],
        'name'=>'Architecture Quantique','icon'=>'⚛️','cost'=>380,'money_cost'=>38000,
        'desc'=>'Capacité de tous les serveurs ×2! Débloque le Serveur Quantique.',
        'effect'=>'Multiplicateur ×2. Débloque: Serveur Quantique.',
        'unlocks'=>['server:QUANTUM'],
    ],

    // ── SW — Logiciel & IA ────────────────────────────────────
    'SW_1' => [
        'id'=>'SW_1','branch'=>'SW','tier'=>1,'requires'=>null,
        'name'=>'Monitoring Automatique','icon'=>'📊','cost'=>70,'money_cost'=>7000,
        'desc'=>'Risque de panne réduit de 45%. Serveurs plus stables et fiables.',
        'effect'=>'Serveurs bien plus stables.',
        'unlocks'=>[],
    ],
    'SW_2' => [
        'id'=>'SW_2','branch'=>'SW','tier'=>2,'requires'=>['SW_1'],
        'name'=>'Optimisation IA','icon'=>'🤖','cost'=>190,'money_cost'=>19000,
        'desc'=>'Techniciens maintiennent 10 serveurs. Débloque le Data Scientist et le Serveur Edge.',
        'effect'=>'Débloque: Data Scientist, Serveur Edge.',
        'unlocks'=>['employee:DATASCI','server:EDGE'],
    ],
    'SW_3' => [
        'id'=>'SW_3','branch'=>'SW','tier'=>3,'requires'=>['SW_2'],
        'name'=>'Plateforme ML','icon'=>'🧠','cost'=>430,'money_cost'=>43000,
        'desc'=>'Revenus contrats +35%. Débloque les contrats Tier 4.',
        'effect'=>'+35% revenus. Accès Hyperscale/IA.',
        'unlocks'=>[],
    ],

    // ── SEC — Sécurité ────────────────────────────────────────
    'SEC_1' => [
        'id'=>'SEC_1','branch'=>'SEC','tier'=>1,'requires'=>null,
        'name'=>'Pare-feu Avancé','icon'=>'🔥','cost'=>55,'money_cost'=>5500,
        'desc'=>'Risque de panne réduit -30%. Débloque la Salle Sécurité et l\'Agent Sécu. avancé.',
        'effect'=>'Combiné monitoring: quasi-immunité. Débloque: Salle Sécurité.',
        'unlocks'=>['room:SECURITY'],
    ],
    'SEC_2' => [
        'id'=>'SEC_2','branch'=>'SEC','tier'=>2,'requires'=>['SEC_1'],
        'name'=>'Redondance N+1','icon'=>'🔄','cost'=>150,'money_cost'=>15000,
        'desc'=>'Serveurs en panne conservent 35% de leur capacité.',
        'effect'=>'Panne partielle ≠ perte totale.',
        'unlocks'=>[],
    ],
    'SEC_3' => [
        'id'=>'SEC_3','branch'=>'SEC','tier'=>3,'requires'=>['SEC_2'],
        'name'=>'Auto-réparation','icon'=>'🛡️','cost'=>320,'money_cost'=>32000,
        'desc'=>'Serveurs se réparent seuls même sans technicien.',
        'effect'=>'Plus jamais de panne permanente.',
        'unlocks'=>[],
    ],

    // ── EQUIP — Équipements & Pièces ──────────────────────────
    'EQUIP_1' => [
        'id'=>'EQUIP_1','branch'=>'EQUIP','tier'=>1,'requires'=>null,
        'name'=>'Câblage Structuré','icon'=>'🔌','cost'=>80,'money_cost'=>8000,
        'desc'=>'Les Salles Réseau donnent +7 %/cellule au lieu de +4 %/cellule. Débloque l\'Admin Réseau.',
        'effect'=>'Bonus réseau: 7 %/cellule. Débloque: Admin Réseau.',
        'unlocks'=>['employee:NETADMIN'],
    ],
    'EQUIP_2' => [
        'id'=>'EQUIP_2','branch'=>'EQUIP','tier'=>2,'requires'=>['EQUIP_1'],
        'name'=>'Onduleur Smart','icon'=>'🔋','cost'=>200,'money_cost'=>20000,
        'desc'=>'Débloque la Salle Onduleur (UPS). Serveurs -50% de dégradation en cas de surcharge.',
        'effect'=>'Débloque: Salle Onduleur (UPS).',
        'unlocks'=>['room:UPS'],
    ],
    'EQUIP_3' => [
        'id'=>'EQUIP_3','branch'=>'EQUIP','tier'=>3,'requires'=>['EQUIP_2'],
        'name'=>'Climatisation N+2','icon'=>'🌡️','cost'=>400,'money_cost'=>40000,
        'desc'=>'Débloque la Salle HyperRefroidissement (50 refr./cellule).',
        'effect'=>'Débloque: HyperRefroidissement.',
        'unlocks'=>['room:HYPERCOOL'],
    ],

    // ── TEAM — Équipes & Ressources Humaines ──────────────────
    'TEAM_1' => [
        'id'=>'TEAM_1','branch'=>'TEAM','tier'=>1,'requires'=>null,
        'name'=>'Formation Continue','icon'=>'🎓','cost'=>100,'money_cost'=>10000,
        'desc'=>'Techniciens maintiennent +2 serveurs supplémentaires. Débloque le Manager et l\'Architecte Système.',
        'effect'=>'Débloque: Manager + Architecte Système.',
        'unlocks'=>['employee:MANAGER','employee:SYSARCHI'],
    ],
    'TEAM_2' => [
        'id'=>'TEAM_2','branch'=>'TEAM','tier'=>2,'requires'=>['TEAM_1'],
        'name'=>'Certification Cloud','icon'=>'☁️','cost'=>250,'money_cost'=>25000,
        'desc'=>'Dégradation serveurs -20%. Débloque l\'Ingénieur DevOps.',
        'effect'=>'Débloque: Ingénieur DevOps.',
        'unlocks'=>['employee:DEVOPS'],
    ],
    'TEAM_3' => [
        'id'=>'TEAM_3','branch'=>'TEAM','tier'=>3,'requires'=>['TEAM_2'],
        'name'=>'Culture Innovation','icon'=>'🚀','cost'=>550,'money_cost'=>55000,
        'desc'=>'Chercheurs génèrent +50% RP. Débloque le Centre de Recherche et le Data Scientist.',
        'effect'=>'Débloque: Centre de Recherche (BIOLAB).',
        'unlocks'=>['room:BIOLAB'],
    ],
];

// ── CLIENTS PAR ABONNEMENT ────────────────────────────────────
// tier SMALL/MEDIUM/LARGE/HYPERSCALE, required_cap en UC, monthly_rev en $/mois
const CLIENT_POOL = [
    // SMALL — réputation 0+
    ['name'=>'Startup Agile',        'tier'=>'SMALL',      'required_cap'=>15,   'monthly_rev'=>480,   'min_rep'=>0],
    ['name'=>'Blog Communautaire',   'tier'=>'SMALL',      'required_cap'=>20,   'monthly_rev'=>620,   'min_rep'=>0],
    ['name'=>'PME Locale',           'tier'=>'SMALL',      'required_cap'=>35,   'monthly_rev'=>980,   'min_rep'=>0],
    ['name'=>'Cabinet Médical',      'tier'=>'SMALL',      'required_cap'=>25,   'monthly_rev'=>760,   'min_rep'=>0],
    ['name'=>'École Numérique',      'tier'=>'SMALL',      'required_cap'=>40,   'monthly_rev'=>1100,  'min_rep'=>0],
    ['name'=>'Agence Web',           'tier'=>'SMALL',      'required_cap'=>18,   'monthly_rev'=>560,   'min_rep'=>0],
    // MEDIUM — réputation 30+
    ['name'=>'Banque Régionale',     'tier'=>'MEDIUM',     'required_cap'=>80,   'monthly_rev'=>3200,  'min_rep'=>30],
    ['name'=>'Plateforme E-com',     'tier'=>'MEDIUM',     'required_cap'=>120,  'monthly_rev'=>4800,  'min_rep'=>30],
    ['name'=>'App SaaS B2B',         'tier'=>'MEDIUM',     'required_cap'=>95,   'monthly_rev'=>3800,  'min_rep'=>30],
    ['name'=>'Réseau Médias',        'tier'=>'MEDIUM',     'required_cap'=>150,  'monthly_rev'=>5800,  'min_rep'=>30],
    ['name'=>'Logisticien National', 'tier'=>'MEDIUM',     'required_cap'=>100,  'monthly_rev'=>4200,  'min_rep'=>30],
    ['name'=>'Assureur Régional',    'tier'=>'MEDIUM',     'required_cap'=>110,  'monthly_rev'=>4500,  'min_rep'=>30],
    // LARGE — réputation 55+
    ['name'=>'Grand Groupe Indus.',  'tier'=>'LARGE',      'required_cap'=>280,  'monthly_rev'=>14000, 'min_rep'=>55],
    ['name'=>'Gouvernement Régional','tier'=>'LARGE',      'required_cap'=>400,  'monthly_rev'=>20000, 'min_rep'=>55],
    ['name'=>'Plateforme Streaming', 'tier'=>'LARGE',      'required_cap'=>350,  'monthly_rev'=>17000, 'min_rep'=>55],
    ['name'=>'Fintech Leader',       'tier'=>'LARGE',      'required_cap'=>300,  'monthly_rev'=>15500, 'min_rep'=>55],
    // HYPERSCALE — réputation 75+
    ['name'=>'Hyperscale Cloud Co.', 'tier'=>'HYPERSCALE', 'required_cap'=>800,  'monthly_rev'=>60000, 'min_rep'=>75],
    ['name'=>'IA Nationale',         'tier'=>'HYPERSCALE', 'required_cap'=>1200, 'monthly_rev'=>90000, 'min_rep'=>75],
    ['name'=>'Méga Consortium Tech', 'tier'=>'HYPERSCALE', 'required_cap'=>1000, 'monthly_rev'=>75000, 'min_rep'=>75],
];

// ── BRANCHES DE RECHERCHE ─────────────────────────────────────
const TECH_BRANCHES = [
    'INFRA' => ['name'=>'Infrastructure',  'icon'=>'⚡',  'color'=>'#e6c000', 'desc'=>'Puissance électrique & physical layer'],
    'HW'    => ['name'=>'Matériel',        'icon'=>'💾',  'color'=>'#58a6ff', 'desc'=>'Capacité et types de serveurs'],
    'SW'    => ['name'=>'Logiciel & IA',   'icon'=>'🤖',  'color'=>'#3fb950', 'desc'=>'Logiciel, monitoring et intelligence'],
    'SEC'   => ['name'=>'Sécurité',        'icon'=>'🛡️',  'color'=>'#f85149', 'desc'=>'Résilience et protection'],
    'EQUIP' => ['name'=>'Équipements',     'icon'=>'🔌',  'color'=>'#fb923c', 'desc'=>'Nouvelles pièces d\'infrastructure'],
    'TEAM'  => ['name'=>'Équipes',         'icon'=>'👥',  'color'=>'#22d3ee', 'desc'=>'Spécialisations et nouvelles recrues'],
];
