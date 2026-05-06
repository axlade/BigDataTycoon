# 🎮 Système de Concurrents - Documentation

## Vue d'ensemble
Le système de concurrents ajoute une dimension stratégique compétitive au jeu. Les concurrents IA tentent régulièrement de vous nuire par diverses attaques.

## Fonctionnalités

### 1. **Types d'Attaques**

#### 🔓 Piratage (HACK)
- Le concurrent tente de vous pirater vos systèmes
- Vous devez soit **payer une rançon** (3000-5000$) soit **réussir un mini-jeu de défense**
- Le mini-jeu: Tapez rapidement la bonne séquence de touches (ARROW) avant le timeout (15s)
- Score >= 60% = défense réussie (attaque neutralisée)
- Score < 60% = vous perdez l'argent de la rançon

#### 📋 Vol de Contrat (STEAL_CONTRACT)
- Un concurrent vole l'un de vos contrats actifs
- Le contrat devient à nouveau disponible mais vous ne perceviez plus ses revenus
- Coût: 2x le salaire mensuel du contrat volé
- Peut être payé ou défendu par mini-jeu

#### 🧬 Innovation Concurrente (INNOVATION)
- Le concurrent crée une nouvelle technologie
- Cela réduit votre réputation de 3-5 points
- Affiche dans le panel des concurrents
- Augmente le "technology_level" du concurrent

#### ⚙️ Sabotage (SABOTAGE)
- Endommagé l'un de vos serveurs (santé -30)
- Coût au joueur: 3000$
- Cible un serveur aléatoire de votre datacenter

#### 📢 Diffamation (REPUTATION_SMEAR)
- Campagne de diffamation qui réduit votre réputation
- Moins coûteuse (1500$) mais très ennuyeuse
- Impact: -2 à -4 points de réputation

### 2. **Concurrents**

Il y a 4 concurrents IA différents:
- **TechCorp International** (Normal)
- **CloudMax Systems** (Faible)
- **Quantum Servers Inc** (Fort)
- **DataFlow Networks** (Normal)

Chacun a des stats:
- **Level**: Weak, Normal, Strong, Genius (détermine la puissance)
- **Power**: Pourcentage de puissance (affecte la stratégie d'attaque)
- **Reputation**: Leur réputation sur le marché
- **Technology Level**: Nombre d'innovations créées
- **Attack Cooldown**: Nombre de jours avant la prochaine attaque possible

### 3. **Système de Défense**

**Deux options pour défendre:**

#### Option 1: Payer (💰)
- Paiement immédiat de la rançon
- Coût varie selon le type d'attaque (1500-8000$)
- Attaque neutralisée immédiatement

#### Option 2: Mini-jeu (🎮)
- Défi de sécurité cybernétique
- Frais de base: 0$
- Score >= 60% = Succès + bonus de 500$ + attaque neutralisée
- Score < 60% = Vous perdez la rançon complète

### 4. **Stratégies des Concurrents**

Les concurrents choisissent leurs attaques selon:
- Leur niveau de puissance
- Votre richesse
- Votre réputation
- Un système de cooldown pour éviter le spam

**Stratégies par niveau:**
- **Génie (>70 pouvoir)**: Piratage, Vol de contrat, Sabotage agressif
- **Fort (>50 pouvoir)**: Piratage, Diffamation, Innovations
- **Normal/Faible**: Diffamation et Innovations principalement

### 5. **Panel des Concurrents** (⚔️ Rivaux)

Accès: Bouton "⚔️ Rivaux" dans la barre de navigation inférieure

Affiche:
- Liste de tous les concurrents avec leurs stats
- Leurs innovations actuelles
- **Attaques en cours** avec deux boutons d'action:
  - 💰 Payer [montant]
  - 🎮 Mini-jeu

## Intégration Technique

### Fichiers Créés/Modifiés

**Nouvelles classes:**
- `src/Competitor.php` - Logique complète des concurrents

**Nouveaux endpoints API:**
- `api/competitor.php` - Gérer les attaques et défenses

**Modifications d'interface:**
- `assets/js/ui.js` - Panel des concurrents + mini-jeu
- `index.php` - Bouton de navigation des rivaux

**Modifications du backend:**
- `src/Tick.php` - Tick quotidien des concurrents
- `src/Game.php` - Initialisation et état des concurrents

**Base de données:**
- `sql/migration_v4.sql` - Tables competitors, competitor_attacks, competitor_innovations

### Tables de données

**competitors**
- id, game_id, name, level, power, money, reputation, technology_level, last_attack_day, attack_cooldown, status, created_day

**competitor_attacks**
- id, game_id, competitor_id, attack_type, target_id, impact, cost_to_player, reputation_delta, status, day_triggered, day_resolved, defense_choice, mini_game_score

**competitor_innovations**
- id, game_id, competitor_id, innovation_name, effect, day_created, player_reputation_hit

## Installation

1. Accédez à `/datacenter/migrate-v4.php` via le navigateur
2. La migration s'exécutera automatiquement
3. Créez une nouvelle partie pour voir les concurrents démarrer

## Évolution Future

Possibilités d'extension:
- Alliances/contrats avec les concurrents
- Destruction de concurrents (rachat/faillite)
- Espionnage industriel pour découvrir leurs plans
- Système de score de victoire milliardaire
- Bourse de valeurs affectée par les attaques
- Augmentation progressive de la difficulté
