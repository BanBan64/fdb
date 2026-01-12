# Spécifications Complètes - Application de Gestion des Plannings DPS
## Fêtes de Bayonne - Protection Civile des Pyrénées Atlantiques

**Version:** 1.0  
**Date:** Décembre 2025  
**Client:** Alban DAVANCAZE, Président PC64  
**URL de déploiement:** https://www.myprotec.org/fdb

---

# TABLE DES MATIÈRES

1. [Contexte et Objectifs](#1-contexte-et-objectifs)
2. [Glossaire et Terminologie](#2-glossaire-et-terminologie)
3. [Architecture Technique](#3-architecture-technique)
4. [Modèle de Données](#4-modèle-de-données)
5. [Fonctionnalités Détaillées](#5-fonctionnalités-détaillées)
6. [Règles Métier](#6-règles-métier)
7. [Interface Utilisateur](#7-interface-utilisateur)
8. [Génération de Documents](#8-génération-de-documents)
9. [Sécurité et Authentification](#9-sécurité-et-authentification)
10. [Données de Référence](#10-données-de-référence)

---

# 1. CONTEXTE ET OBJECTIFS

## 1.1 Contexte

La Protection Civile des Pyrénées Atlantiques (PC64) organise chaque année les Dispositifs Prévisionnels de Secours (DPS) pendant les Fêtes de Bayonne, un événement majeur de 5 jours et 5 nuits. L'organisation nécessite la coordination de plus de 150 bénévoles provenant de nombreux départements français.

Actuellement, la gestion se fait via :
- Un fichier Excel pour la base de données des bénévoles et leurs compétences
- Un fichier Excel pour le planning visuel
- Un fichier Word pour le publipostage des plannings individuels
- Un formulaire JotForm pour les inscriptions des renforts extérieurs

## 1.2 Objectifs de l'Application

L'application web doit permettre de :

1. **Centraliser** toutes les données (bénévoles, compétences, DPS, affectations)
2. **Simplifier** la création et la modification des plannings
3. **Automatiser** les vérifications (compétences, repos, contraintes)
4. **Générer** automatiquement les documents (plannings PDF, récapitulatifs)
5. **Collaborer** entre le président et ses adjoints avec des droits différenciés

## 1.3 Périmètre Fonctionnel

| Fonctionnalité | Inclus | Exclus |
|----------------|--------|--------|
| Gestion des bénévoles | ✅ | |
| Gestion des compétences | ✅ | |
| Gestion des DPS (CRUD complet) | ✅ | |
| Formulaire d'inscription intégré | ✅ | |
| Planification avec drag & drop | ✅ | |
| Vérification automatique des contraintes | ✅ | |
| Export PDF plannings individuels | ✅ | |
| Récapitulatif par département | ✅ | |
| Calcul des heures et remboursements | ✅ | |
| Gestion multi-utilisateurs avec droits | ✅ | |
| Envoi automatique d'emails | | ❌ (V2) |
| Application mobile native | | ❌ |

---

# 2. GLOSSAIRE ET TERMINOLOGIE

## 2.1 Termes Métier

| Terme | Définition |
|-------|------------|
| **DPS** | Dispositif Prévisionnel de Secours - Une mission de secourisme |
| **PC64** | Protection Civile des Pyrénées Atlantiques (département organisateur) |
| **Renfort** | Bénévole venant d'un autre département que le 64 |
| **Poste** | Position/rôle à occuper dans un DPS (ex: Chef d'équipe, Equipier) |
| **VPS/VPSP** | Véhicule de Premiers Secours (Prompt) |
| **VTP** | Véhicule de Transport de Personnel |
| **VL** | Véhicule Léger |
| **PRM** | Poste de Régulation Médicale |
| **PMA** | Poste Médical Avancé |
| **IUT** | Site de l'Université (lieu de DPS) |

## 2.2 Compétences

| Code | Libellé Complet | Niveau Hiérarchique |
|------|-----------------|---------------------|
| CDD | Chef de Dispositif | 1 (plus élevé) |
| CS | Chef de Secteur | 2 |
| CP | Chef de Poste | 3 |
| CE | Chef d'Équipe | 4 |
| PSE2 | Équipier Secouriste | 5 |
| PSE1 | Secouriste | 6 (plus bas) |
| LAT | Logisticien | Spécialité |
| OPC | Opérateur PC | Spécialité |
| Com | Photos/Vidéos Communication | Spécialité |
| IDE | Infirmier Diplômé d'État | Médical |
| Méd | Médecin | Médical |
| AEP1 | Aide et Écoute Psychologique N1 | Spécialité |
| AEP2 | Aide et Écoute Psychologique N2 | Spécialité |
| P.VPS | Permis VPS (conduite véhicule secours) | Permis |
| PES | Pilotage Embarcation de Sauvetage | Permis |
| BNSSA | Brevet National Sécurité Sauvetage Aquatique | Diplôme |

## 2.3 Volontariats Spéciaux

| Code | Description | Règle |
|------|-------------|-------|
| LOG | Volontaire équipe logistique | Indicatif seulement (d'autres peuvent être désignés) |
| VAC | Volontaire arène courses de vaches | **Obligatoire** pour être affecté dans l'arène |

---

# 3. ARCHITECTURE TECHNIQUE

## 3.1 Stack Technique Recommandée

### Frontend
```
- Framework: React 18+ ou Vue.js 3+
- UI Components: Tailwind CSS + shadcn/ui ou Vuetify
- State Management: Redux Toolkit ou Pinia
- Drag & Drop: @dnd-kit/core ou vue-draggable
- Calendrier/Planning: FullCalendar ou @schedule-x
```

### Backend
```
- Runtime: Node.js 20+ avec Express ou Fastify
  OU
- Framework: Laravel 11+ (PHP 8.3+)
- API: REST ou GraphQL
```

### Base de Données
```
- PostgreSQL 16+ (recommandé)
  OU
- MySQL 8.0+
```

### Génération PDF
```
- Puppeteer (Node.js)
- DomPDF (Laravel)
- ou WeasyPrint (Python)
```

### Hébergement
```
- Serveur: VPS ou mutualisé compatible
- URL: https://www.myprotec.org/fdb
- SSL: Obligatoire (Let's Encrypt)
```

## 3.2 Diagramme d'Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                        FRONTEND (SPA)                           │
│  ┌──────────┐ ┌──────────┐ ┌──────────┐ ┌──────────┐           │
│  │ Planning │ │Bénévoles │ │   DPS    │ │ Rapports │           │
│  │   View   │ │  CRUD    │ │   CRUD   │ │   PDF    │           │
│  └──────────┘ └──────────┘ └──────────┘ └──────────┘           │
└─────────────────────────────────────────────────────────────────┘
                              │
                              │ HTTPS / REST API
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                         BACKEND (API)                           │
│  ┌──────────┐ ┌──────────┐ ┌──────────┐ ┌──────────┐           │
│  │   Auth   │ │ Business │ │Validation│ │   PDF    │           │
│  │  Module  │ │  Logic   │ │  Engine  │ │Generator │           │
│  └──────────┘ └──────────┘ └──────────┘ └──────────┘           │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                      BASE DE DONNÉES                            │
│  ┌──────────┐ ┌──────────┐ ┌──────────┐ ┌──────────┐           │
│  │  Users   │ │Bénévoles │ │   DPS    │ │Affectat° │           │
│  │  Roles   │ │Compétenc │ │  Postes  │ │Véhicules │           │
│  └──────────┘ └──────────┘ └──────────┘ └──────────┘           │
└─────────────────────────────────────────────────────────────────┘
```

---

# 4. MODÈLE DE DONNÉES

## 4.1 Diagramme Entité-Relation (Simplifié)

```
┌─────────────┐       ┌─────────────┐       ┌─────────────┐
│    User     │       │ Departement │       │ Competence  │
├─────────────┤       ├─────────────┤       ├─────────────┤
│ id          │       │ code (PK)   │       │ id          │
│ email       │       │ nom         │       │ code        │
│ password    │       │ email_resp  │       │ libelle     │
│ role        │       │ km_aller    │       │ niveau_hier │
│ nom         │       └─────────────┘       │ type        │
│ prenom      │              │              └─────────────┘
└─────────────┘              │                    │
                             │                    │
                             ▼                    ▼
                    ┌─────────────────────────────────┐
                    │          Benevole               │
                    ├─────────────────────────────────┤
                    │ id                              │
                    │ nom                             │
                    │ prenom                          │
                    │ date_naissance                  │
                    │ sexe (H/F)                      │
                    │ departement_code (FK)           │
                    │ email                           │
                    │ telephone                       │
                    │ volontaire_log (boolean)        │
                    │ volontaire_vac (boolean)        │
                    │ est_mineur (computed)           │
                    └─────────────────────────────────┘
                              │
                              │ N:M
                              ▼
                    ┌─────────────────────────────────┐
                    │     Benevole_Competence         │
                    ├─────────────────────────────────┤
                    │ benevole_id (FK)                │
                    │ competence_id (FK)              │
                    │ date_obtention                  │
                    └─────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                            DPS                                  │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ nom                                                             │
│ type (NUIT, JOUR)                                               │
│ date                                                            │
│ heure_rassemblement                                             │
│ heure_debut                                                     │
│ heure_fin                                                       │
│ lieu                                                            │
│ description                                                     │
│ mineurs_autorises (boolean)                                     │
│ actif (boolean)                                                 │
└─────────────────────────────────────────────────────────────────┘
                              │
                              │ 1:N
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                           Poste                                 │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ dps_id (FK)                                                     │
│ nom                                                             │
│ secteur                                                         │
│ competence_requise_id (FK)                                      │
│ ordre_affichage                                                 │
│ necessite_permis_vps (boolean)                                  │
│ necessite_volontaire_vac (boolean)                              │
│ description                                                     │
└─────────────────────────────────────────────────────────────────┘
                              │
                              │ 1:N
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                        Affectation                              │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ poste_id (FK)                                                   │
│ benevole_id (FK)                                                │
│ date_affectation                                                │
│ affecte_par_user_id (FK)                                        │
│ notes                                                           │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                         Vehicule                                │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ departement_code (FK)                                           │
│ type (VPS, VTP, VL, PERSO)                                      │
│ immatriculation                                                 │
│ marque_modele                                                   │
│ indicatif (ex: RHUNE, IPARLA, AYOUS...)                         │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                     Vehicule_DPS                                │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ vehicule_id (FK)                                                │
│ dps_id (FK)                                                     │
│ numero_vps (1-12)                                               │
│ en_reserve (boolean)                                            │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                      Inscription                                │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ departement_code (FK)                                           │
│ nom_demandeur                                                   │
│ email_demandeur                                                 │
│ numero_eprotec                                                  │
│ jour_arrivee                                                    │
│ date_soumission                                                 │
│ statut (EN_ATTENTE, VALIDEE, REFUSEE)                           │
│ nb_vps                                                          │
│ nb_vtp                                                          │
│ nb_autres_vehicules                                             │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                  Inscription_Benevole                           │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ inscription_id (FK)                                             │
│ nom                                                             │
│ prenom                                                          │
│ est_chef_detachement (boolean)                                  │
│ dispo_mercredi (boolean)                                        │
│ dispo_jeudi (boolean)                                           │
│ dispo_vendredi (boolean)                                        │
│ dispo_samedi (boolean)                                          │
│ dispo_dimanche (boolean)                                        │
│ volontaire_vac (boolean)                                        │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────┐
│                      Edition                                    │
├─────────────────────────────────────────────────────────────────┤
│ id                                                              │
│ annee                                                           │
│ date_debut                                                      │
│ date_fin                                                        │
│ active (boolean)                                                │
│ tarif_heure_is (€)                                              │
│ tarif_jour_vps (€)                                              │
│ tarif_jour_vtp (€)                                              │
│ tarif_jour_vl (€)                                               │
│ tarif_km (€)                                                    │
│ km_locaux_vps_jour (km)                                         │
│ km_locaux_vtp_jour (km)                                         │
└─────────────────────────────────────────────────────────────────┘
```

## 4.2 Tables Détaillées

### Table `users`
```sql
CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    role ENUM('admin', 'adjoint', 'lecteur') NOT NULL DEFAULT 'lecteur',
    actif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

### Table `departements`
```sql
CREATE TABLE departements (
    code VARCHAR(3) PRIMARY KEY,  -- '64', '69', etc.
    nom VARCHAR(100) NOT NULL,
    email_responsable VARCHAR(255),
    km_aller INTEGER DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

### Table `competences`
```sql
CREATE TABLE competences (
    id SERIAL PRIMARY KEY,
    code VARCHAR(10) UNIQUE NOT NULL,
    libelle VARCHAR(100) NOT NULL,
    niveau_hierarchique INTEGER,  -- 1=CDD (plus haut), 6=PSE1 (plus bas), NULL=spécialité
    type ENUM('operationnel', 'medical', 'permis', 'specialite') NOT NULL,
    description TEXT
);
```

### Table `benevoles`
```sql
CREATE TABLE benevoles (
    id SERIAL PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    date_naissance DATE,
    sexe ENUM('H', 'F') NOT NULL,
    departement_code VARCHAR(3) REFERENCES departements(code),
    email VARCHAR(255),
    telephone VARCHAR(20),
    volontaire_log BOOLEAN DEFAULT FALSE,
    volontaire_vac BOOLEAN DEFAULT FALSE,
    actif BOOLEAN DEFAULT TRUE,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Index pour recherche rapide
    INDEX idx_departement (departement_code),
    INDEX idx_nom_prenom (nom, prenom)
);
```

### Table `benevole_competences`
```sql
CREATE TABLE benevole_competences (
    benevole_id INTEGER REFERENCES benevoles(id) ON DELETE CASCADE,
    competence_id INTEGER REFERENCES competences(id) ON DELETE CASCADE,
    date_obtention DATE,
    PRIMARY KEY (benevole_id, competence_id)
);
```

### Table `editions`
```sql
CREATE TABLE editions (
    id SERIAL PRIMARY KEY,
    annee INTEGER UNIQUE NOT NULL,
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    active BOOLEAN DEFAULT FALSE,
    tarif_heure_is DECIMAL(10,2) DEFAULT 4.00,
    tarif_jour_vps DECIMAL(10,2) DEFAULT 290.00,
    tarif_jour_vtp DECIMAL(10,2) DEFAULT 100.00,
    tarif_jour_vl DECIMAL(10,2) DEFAULT 75.00,
    tarif_km DECIMAL(10,4) DEFAULT 0.50,
    km_locaux_vps_jour INTEGER DEFAULT 40,
    km_locaux_vtp_jour INTEGER DEFAULT 10,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

### Table `dps`
```sql
CREATE TABLE dps (
    id SERIAL PRIMARY KEY,
    edition_id INTEGER REFERENCES editions(id),
    nom VARCHAR(200) NOT NULL,
    type ENUM('NUIT', 'JOUR') NOT NULL,
    categorie VARCHAR(100),  -- 'Courses de vaches', 'Roi Léon', etc.
    date DATE NOT NULL,
    heure_rassemblement TIME,
    heure_debut TIME NOT NULL,
    heure_fin TIME NOT NULL,
    lieu VARCHAR(200),
    description TEXT,
    mineurs_autorises BOOLEAN DEFAULT TRUE,
    actif BOOLEAN DEFAULT TRUE,
    ordre_affichage INTEGER DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_edition_date (edition_id, date),
    INDEX idx_type (type)
);
```

### Table `postes`
```sql
CREATE TABLE postes (
    id SERIAL PRIMARY KEY,
    dps_id INTEGER REFERENCES dps(id) ON DELETE CASCADE,
    nom VARCHAR(200) NOT NULL,
    secteur VARCHAR(100),  -- 'COMMANDEMENT', 'PRM', 'VPS 1', 'ARENE', etc.
    competence_requise_id INTEGER REFERENCES competences(id),
    ordre_affichage INTEGER DEFAULT 0,
    necessite_permis_vps BOOLEAN DEFAULT FALSE,
    necessite_volontaire_vac BOOLEAN DEFAULT FALSE,
    vehicule_associe VARCHAR(50),  -- 'VPS 1', 'VPS 2', etc.
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_dps (dps_id),
    INDEX idx_secteur (secteur)
);
```

### Table `affectations`
```sql
CREATE TABLE affectations (
    id SERIAL PRIMARY KEY,
    poste_id INTEGER REFERENCES postes(id) ON DELETE CASCADE,
    benevole_id INTEGER REFERENCES benevoles(id) ON DELETE CASCADE,
    date_affectation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    affecte_par_user_id INTEGER REFERENCES users(id),
    notes TEXT,
    
    UNIQUE (poste_id),  -- Un seul bénévole par poste
    INDEX idx_benevole (benevole_id),
    INDEX idx_poste (poste_id)
);
```

### Table `vehicules`
```sql
CREATE TABLE vehicules (
    id SERIAL PRIMARY KEY,
    departement_code VARCHAR(3) REFERENCES departements(code),
    type ENUM('VPS', 'VPSP', 'VTP', 'VL', 'VLHR', 'PERSO') NOT NULL,
    immatriculation VARCHAR(20),
    marque_modele VARCHAR(100),
    indicatif VARCHAR(50),  -- 'RHUNE', 'IPARLA', 'AYOUS', 'OSSAU', 'ASPE'
    actif BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

### Table `vehicule_dps`
```sql
CREATE TABLE vehicule_dps (
    id SERIAL PRIMARY KEY,
    vehicule_id INTEGER REFERENCES vehicules(id),
    dps_id INTEGER REFERENCES dps(id) ON DELETE CASCADE,
    numero_vps INTEGER,  -- 1-12
    en_reserve BOOLEAN DEFAULT FALSE,
    
    UNIQUE (dps_id, numero_vps),
    INDEX idx_dps (dps_id)
);
```

### Table `inscriptions`
```sql
CREATE TABLE inscriptions (
    id SERIAL PRIMARY KEY,
    edition_id INTEGER REFERENCES editions(id),
    departement_code VARCHAR(3) REFERENCES departements(code),
    nom_demandeur VARCHAR(200) NOT NULL,
    email_demandeur VARCHAR(255) NOT NULL,
    numero_eprotec VARCHAR(50),
    jour_arrivee VARCHAR(100),
    date_soumission TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    statut ENUM('EN_ATTENTE', 'VALIDEE', 'REFUSEE') DEFAULT 'EN_ATTENTE',
    nb_vps INTEGER DEFAULT 0,
    nb_vtp INTEGER DEFAULT 0,
    nb_autres_vehicules INTEGER DEFAULT 0,
    notes_admin TEXT,
    validee_par_user_id INTEGER REFERENCES users(id),
    date_validation TIMESTAMP
);
```

### Table `inscription_benevoles`
```sql
CREATE TABLE inscription_benevoles (
    id SERIAL PRIMARY KEY,
    inscription_id INTEGER REFERENCES inscriptions(id) ON DELETE CASCADE,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    role VARCHAR(100),  -- 'Chef de détachement', 'Secouriste n°2', etc.
    est_chef_detachement BOOLEAN DEFAULT FALSE,
    dispo_mercredi BOOLEAN DEFAULT TRUE,
    dispo_jeudi BOOLEAN DEFAULT TRUE,
    dispo_vendredi BOOLEAN DEFAULT TRUE,
    dispo_samedi BOOLEAN DEFAULT TRUE,
    dispo_dimanche BOOLEAN DEFAULT TRUE,
    volontaire_vac BOOLEAN DEFAULT FALSE,
    benevole_id INTEGER REFERENCES benevoles(id),  -- Lié après validation
    
    INDEX idx_inscription (inscription_id)
);
```

---

# 5. FONCTIONNALITÉS DÉTAILLÉES

## 5.1 Gestion des Éditions

Chaque année correspond à une "édition" des Fêtes de Bayonne.

### Fonctionnalités
- Créer une nouvelle édition avec les dates et tarifs
- Dupliquer une édition précédente (avec tous les DPS et postes)
- Activer/désactiver une édition
- Modifier les tarifs de remboursement

### Interface
- Liste des éditions avec statut
- Formulaire de création/modification
- Bouton "Dupliquer depuis l'année précédente"

## 5.2 Gestion des DPS (CRUD Complet)

### Fonctionnalités

#### Créer un DPS
- Formulaire avec : nom, type (NUIT/JOUR), catégorie, date, horaires, lieu
- Option "Mineurs autorisés"
- Ajout des postes avec compétences requises

#### Modifier un DPS
- Modification de tous les champs
- Ajout/suppression/modification des postes
- Réorganisation de l'ordre des postes (drag & drop)

#### Supprimer un DPS
- Confirmation obligatoire
- Suppression en cascade des postes et affectations

#### Dupliquer un DPS
- Copier un DPS existant vers une autre date
- Conserver la structure des postes

### Structure d'un DPS Type (Exemple: Nuit)

```
DPS: NUIT 1 - Mercredi 09/07
├── COMMANDEMENT
│   ├── Chef de Dispositif (CDD requis)
│   └── Chef de Dispositif Adjoint (CS requis)
├── SECTEUR 1
│   ├── Chef d'équipe - Accueil Tri (CE requis)
│   ├── Equipier Secouriste - Petits Soins (PSE2 requis)
│   ├── Equipier Secouriste - Petits Soins (PSE2 requis)
│   ├── Chef d'équipe - Portail (CE requis)
│   └── Equipier Secouriste - Portail (PSE2 requis)
├── SECTEUR 2
│   ├── Chef de Secteur (CS requis)
│   ├── Chef d'équipe (CE requis)
│   └── Equipier Secouriste x6 (PSE2 requis)
├── EQUIPE LOGISTIQUE
│   ├── Logisticien (LAT requis)
│   └── Logisticien (LAT requis)
├── PRM
│   ├── Chef de Secteur (CS requis)
│   ├── Opérateur Radio (OPC requis)
│   └── Opérateur Téléphone (OPC requis)
├── VPSP 1 à 12
│   ├── Chef d'équipe (CE requis)
│   ├── Chauffeur (P.VPS requis)
│   ├── Equipier Secouriste (PSE2 requis)
│   └── Equipier Secouriste ou Secouriste (PSE1 requis)
├── PMA IUT
│   ├── Chef de Secteur (CS requis)
│   ├── Opérateur Transfert (OPC requis)
│   ├── Equipiers Accueil Tri x2 (PSE2 requis)
│   ├── Secouristes Accueil Tri x2 (PSE1 requis)
│   ├── Logisticiens Accueil Tri x2 (LAT requis)
│   ├── Chef d'équipe Portail (CE requis)
│   ├── Equipiers Portail x4 (PSE2 requis)
│   └── Secouriste Portail (PSE1 requis)
├── PMA ALBERT 1ER
│   ├── Chef de Secteur (CS requis)
│   ├── Chef d'équipe (CE requis)
│   ├── Equipiers Secouristes x3 (PSE2 requis)
│   └── Secouriste (PSE1 requis)
├── EQUIPE PEDESTRE BRAVO
│   ├── Chef d'équipe (CE requis)
│   └── Equipier Secouriste (PSE2 requis)
├── EQUIPE PEDESTRE CHARLIE
│   ├── Chef d'équipe (CE requis)
│   └── Equipier Secouriste (PSE2 requis)
└── EQUIPE PEDESTRE UNIFORM (Nuit 5 uniquement)
    ├── Chef d'équipe (CE requis)
    └── Equipiers Secouristes x3 (PSE2 requis)
```

## 5.3 Gestion des Bénévoles

### Fonctionnalités
- CRUD complet des bénévoles
- Attribution des compétences
- Filtrage par département, compétence, disponibilité
- Import depuis fichier Excel/CSV
- Marquage volontaire LOG et VAC

### Champs Bénévole
- Nom, Prénom
- Date de naissance (calcul automatique âge et statut mineur)
- Sexe (H/F)
- Département d'appartenance
- Email, Téléphone
- Compétences (multi-select)
- Volontaire Logistique (LOG)
- Volontaire Arène Vaches (VAC)
- Notes

### Vues
- Liste avec filtres et recherche
- Fiche individuelle avec planning
- Vue par département

## 5.4 Formulaire d'Inscription (Renforts Extérieurs)

Remplace le formulaire JotForm actuel.

### Champs du Formulaire

**Informations Département**
- Département (liste déroulante des départements français)
- Nom du demandeur (Président ou DDO)
- Email du demandeur
- Numéro eProtec

**Informations Arrivée**
- Jour d'arrivée prévu
- Nombre d'IS engagés

**Liste des Bénévoles**
Pour chaque bénévole :
- Nom, Prénom
- Rôle (Chef de détachement, Secouriste n°2, etc.)
- Disponibilités (checkboxes Mer/Jeu/Ven/Sam/Dim)
- Volontaire arène vaches (checkbox)

**Véhicules**
- Nombre de VPS
- Nombre de VTP
- Nombre autres véhicules

### Workflow
1. Département remplit le formulaire
2. Inscription en statut "EN_ATTENTE"
3. Admin valide → création automatique des bénévoles et véhicules
4. Affectation aux DPS par l'admin

## 5.5 Interface de Planification (Drag & Drop)

### Vue Planning Global
```
┌────────────────────────────────────────────────────────────────────────┐
│  PLANNING FÊTES DE BAYONNE 2025                         [Export PDF]   │
├────────────────────────────────────────────────────────────────────────┤
│  Onglets: [NUITS] [OUVERTURE] [ROI LEON] [KARRIKALDI] [VACHES] [...]   │
├──────────┬──────────┬──────────┬──────────┬──────────┬──────────┬──────┤
│ POSTE    │ NUIT 1   │ NUIT 2   │ NUIT 3   │ NUIT 4   │ NUIT 5   │TOTAL │
│          │ Mer 09/07│ Jeu 10/07│ Ven 11/07│ Sam 12/07│ Dim 13/07│      │
├──────────┼──────────┼──────────┼──────────┼──────────┼──────────┼──────┤
│ COMMAND. │          │          │          │          │          │      │
│ ├ CDD    │[DAVANCAZ]│[DAVANCAZ]│[DAVANCAZ]│[DAVANCAZ]│[DAVANCAZ]│  5   │
│ └ CDA    │[LAGOUARD]│[LAURENT ]│[DAZAT   ]│[SEGRE   ]│[ROBERT  ]│  5   │
├──────────┼──────────┼──────────┼──────────┼──────────┼──────────┼──────┤
│ VPS 1    │          │          │          │          │          │      │
│ ├ CE     │[MAZIMANN]│[LAGOUARD]│[ERROTEB ]│[MAZIMANN]│[PIGNET  ]│  5   │
│ ├ Chauf. │[URGORRY ]│[HASFOUI ]│[FANOUIL ]│[BOURDIEU]│[CORDON  ]│  5   │
│ ├ PSE2   │[DUBOIS  ]│[BARBIER ]│[LESTRU  ]│[SERRA   ]│[ROBIN   ]│  5   │
│ └ PSE1   │[MAIRE   ]│[GEIGER  ]│[SANSOUCY]│[MENGIN  ]│[BEZELIN ]│  5   │
└──────────┴──────────┴──────────┴──────────┴──────────┴──────────┴──────┘
```

### Fonctionnalités Drag & Drop
- Glisser un bénévole depuis la liste vers une case
- Glisser un bénévole d'une case à une autre
- Supprimer en glissant vers la corbeille
- Multi-sélection pour affectation groupée

### Panneau Latéral "Bénévoles Disponibles"
```
┌─────────────────────────────────┐
│ BÉNÉVOLES DISPONIBLES          │
├─────────────────────────────────┤
│ Filtres:                        │
│ [Dpt: ___] [Compét: ___]       │
│ [□ Dispo ce jour] [□ Non aff.] │
├─────────────────────────────────┤
│ 🟢 MAZIMANN Pierre (25)         │
│    CDD CS CE PSE2 P.VPS         │
│    Affecté: 3/5 nuits           │
├─────────────────────────────────┤
│ 🟢 LAURENT Hugo (26)            │
│    CE PSE2 P.VPS VAC            │
│    Affecté: 2/5 nuits           │
├─────────────────────────────────┤
│ 🟡 HAMELIN Ilona (49)           │
│    PSE2 (MINEURE)               │
│    Affecté: 0/5 nuits           │
└─────────────────────────────────┘

Légende:
🟢 Disponible et compétent
🟡 Contrainte (mineur, compétence manquante)
🔴 Indisponible ou déjà affecté
```

### Alertes Temps Réel
- ⚠️ Poste non pourvu
- ⚠️ Compétence insuffisante
- ⚠️ Mineur sur poste interdit
- ⚠️ Chauffeur sans P.VPS
- ⚠️ Arène sans volontaire VAC
- ⚠️ Repos insuffisant (< 6h)
- ℹ️ Déséquilibre participation VPS départements

## 5.6 Vue Planning Individuel

Pour chaque bénévole, afficher son planning personnel.

```
┌────────────────────────────────────────────────────────────────────────┐
│  PLANNING DE: MAZIMANN Pierre (Dpt 25)                  [Export PDF]   │
├────────────────────────────────────────────────────────────────────────┤
│                                                                        │
│  MERCREDI 09/07                                                        │
│  └─ NUIT 1 (19h45-09h) : VPS 1 - Chef d'équipe                        │
│                                                                        │
│  JEUDI 10/07                                                           │
│  ├─ Courses de vaches (16h-20h) : Arène - Equipier                    │
│  └─ NUIT 2 (19h45-09h) : REPOS                                        │
│                                                                        │
│  VENDREDI 11/07                                                        │
│  └─ NUIT 3 (19h45-09h) : PRM - Chef de Secteur                        │
│                                                                        │
│  SAMEDI 12/07                                                          │
│  ├─ Courses de vaches (16h30-20h) : Vigie - Observateur               │
│  └─ NUIT 4 (19h45-09h) : VPS 1 - Chef d'équipe                        │
│                                                                        │
│  DIMANCHE 13/07                                                        │
│  └─ NUIT 5 (19h45-09h) : REPOS                                        │
│                                                                        │
├────────────────────────────────────────────────────────────────────────┤
│  RÉCAPITULATIF                                                         │
│  • Total nuits: 3                                                      │
│  • Total heures: 45h                                                   │
│  • Jours de repos: 2                                                   │
└────────────────────────────────────────────────────────────────────────┘
```

## 5.7 Gestion des Véhicules

### Fonctionnalités
- CRUD des véhicules par département
- Attribution aux DPS (numéro VPS 1-12)
- Gestion des réserves
- Équilibrage automatique suggéré entre départements

### Vue Attribution Véhicules
```
┌──────────┬────────┬────────┬────────┬────────┬────────┐
│          │ NUIT 1 │ NUIT 2 │ NUIT 3 │ NUIT 4 │ NUIT 5 │
├──────────┼────────┼────────┼────────┼────────┼────────┤
│ VPS 1    │ RHUNE  │ RHUNE  │ RHUNE  │ RHUNE  │ RHUNE  │
│ VPS 2    │ IPARLA │ IPARLA │ IPARLA │ IPARLA │ IPARLA │
│ VPS 3    │ AYOUS  │ AYOUS  │ AYOUS  │ AYOUS  │ AYOUS  │
│ VPS 4    │ OSSAU  │ OSSAU  │ OSSAU  │ OSSAU  │ OSSAU  │
│ VPS 5    │ CRF    │ CRF    │ CRF    │ CRF    │ CRF    │
│ VPS 6    │ ASPE   │ ASPE   │ ASPE   │ ASPE   │ ASPE   │
│ VPS 7    │ 57     │ 85     │ 26     │ 31     │ 81     │
│ VPS 8    │ 31     │ 44     │ 31     │ 69     │ 57     │
│ ...      │ ...    │ ...    │ ...    │ ...    │ ...    │
├──────────┼────────┼────────┼────────┼────────┼────────┤
│ RESERVE  │ 85     │ 58     │ 85     │ 85     │ 87     │
│ RESERVE  │ 87     │ 31     │ 87     │ 57     │ 44     │
└──────────┴────────┴────────┴────────┴────────┴────────┘
```

---

# 6. RÈGLES MÉTIER

## 6.1 Règles de Compétences

### Hiérarchie des Compétences Opérationnelles
```
CDD (niveau 1) > CS (niveau 2) > CP (niveau 3) > CE (niveau 4) > PSE2 (niveau 5) > PSE1 (niveau 6)
```

### Règle de Surqualification
Un bénévole peut être affecté à un poste requérant une compétence **inférieure ou égale** à sa compétence.

**Exemples:**
- Un CS peut occuper un poste CE, PSE2 ou PSE1
- Un CE **ne peut pas** occuper un poste CS
- Un PSE2 **ne peut pas** occuper un poste CE

### Compétences Spéciales (non hiérarchiques)
Ces compétences s'ajoutent aux compétences opérationnelles :
- LAT (Logisticien)
- OPC (Opérateur PC)
- IDE (Infirmier)
- Méd (Médecin)
- P.VPS (Permis)
- etc.

**Règle:** Si un poste requiert une compétence spéciale, le bénévole doit **obligatoirement** posséder cette compétence.

## 6.2 Règles de Contraintes

### Mineurs (< 18 ans au jour du DPS)
| Type de DPS | Autorisé |
|-------------|----------|
| DPS de Nuit | ❌ Interdit |
| DPS de Jour | ✅ Selon configuration du DPS |
| Arène Vaches | À configurer par DPS |

### Permis VPS
- Tout poste "Chauffeur" d'un VPS/VPSP requiert la compétence **P.VPS**
- Vérification automatique obligatoire

### Volontaire Arène (VAC)
- Seuls les bénévoles ayant coché **VAC** peuvent être affectés aux postes marqués "nécessite VAC"
- Postes concernés : Équipe Arène dans les Courses de Vaches

### Repos
- **Recommandation:** 6h minimum entre deux DPS
- L'application affiche un avertissement si non respecté
- **Pas de blocage** (le planificateur peut passer outre)

## 6.3 Règles d'Équilibrage

### Participation des VPS Extérieurs
- Objectif : équilibrer le nombre de nuits où chaque département engage son VPS
- L'application suggère une répartition équilibrée
- Affichage d'un indicateur de déséquilibre

### Calcul Heures
| Type de DPS | Durée forfaitaire |
|-------------|-------------------|
| Nuit | 11h |
| Journée (DPS classique) | 8h |
| Logistique jour | 10h |
| Journée des enfants | 8h |
| Karrikaldi | 5h |
| Courses de vaches | 4h |
| Défilé officiel | 3h |
| Ouverture | 3h |
| Roi Léon | 2h |

---

# 7. INTERFACE UTILISATEUR

## 7.1 Structure des Pages

```
├── / (Dashboard)
├── /editions
│   ├── /editions (liste)
│   ├── /editions/create
│   └── /editions/:id/edit
├── /dps
│   ├── /dps (liste par édition)
│   ├── /dps/create
│   ├── /dps/:id (détail avec postes)
│   └── /dps/:id/edit
├── /benevoles
│   ├── /benevoles (liste avec filtres)
│   ├── /benevoles/create
│   ├── /benevoles/:id (fiche + planning)
│   ├── /benevoles/:id/edit
│   └── /benevoles/import (import Excel)
├── /planning
│   ├── /planning/nuits
│   ├── /planning/jours
│   ├── /planning/vehicules
│   └── /planning/logistique
├── /inscriptions
│   ├── /inscriptions (liste demandes)
│   ├── /inscriptions/:id (détail + validation)
│   └── /inscription (formulaire public)
├── /rapports
│   ├── /rapports/departements
│   ├── /rapports/benevoles
│   └── /rapports/heures
├── /exports
│   ├── /exports/planning-individuel/:benevole_id
│   └── /exports/recapitulatif-departement/:dpt
├── /admin
│   ├── /admin/users
│   ├── /admin/competences
│   └── /admin/parametres
└── /auth
    ├── /login
    └── /logout
```

## 7.2 Dashboard

```
┌────────────────────────────────────────────────────────────────────────┐
│  🏠 FÊTES DE BAYONNE 2025 - Dashboard                                  │
├────────────────────────────────────────────────────────────────────────┤
│                                                                        │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐   │
│  │ 156         │  │ 14          │  │ 45          │  │ 3           │   │
│  │ Bénévoles   │  │ Départements│  │ DPS         │  │ Inscriptions│   │
│  │ inscrits    │  │ représentés │  │ planifiés   │  │ en attente  │   │
│  └─────────────┘  └─────────────┘  └─────────────┘  └─────────────┘   │
│                                                                        │
│  ┌────────────────────────────────┐  ┌────────────────────────────┐   │
│  │ ALERTES                        │  │ TAUX DE REMPLISSAGE        │   │
│  │ ⚠️ 12 postes non pourvus       │  │ ████████████░░░░ 78%       │   │
│  │ ⚠️ 3 chauffeurs sans P.VPS     │  │                            │   │
│  │ ℹ️ 2 bénévoles < 6h repos      │  │ Nuits: 85%                 │   │
│  └────────────────────────────────┘  │ Jours: 72%                 │   │
│                                      └────────────────────────────┘   │
│                                                                        │
│  ┌────────────────────────────────────────────────────────────────┐   │
│  │ ACTIONS RAPIDES                                                 │   │
│  │ [📋 Planning Nuits] [📋 Planning Jours] [👥 Bénévoles]         │   │
│  │ [📝 Inscriptions]   [📊 Rapports]       [⚙️ Paramètres]        │   │
│  └────────────────────────────────────────────────────────────────┘   │
└────────────────────────────────────────────────────────────────────────┘
```

## 7.3 Composants UI Clés

### Carte Bénévole (draggable)
```
┌─────────────────────────────┐
│ 👤 MAZIMANN Pierre          │
│ Dpt 25 | H | 37 ans         │
│ ──────────────────────────  │
│ 🏅 CDD CS CE PSE2           │
│ 🚗 P.VPS                    │
│ ☑️ VAC                      │
│ ──────────────────────────  │
│ Affecté: 3/5 nuits          │
└─────────────────────────────┘
```

### Case Poste (drop zone)
```
┌─────────────────┐
│ CE - VPS 1      │
│ ═══════════════ │
│ [MAZIMANN P.]   │ ← Nom affiché si affecté
│ (25)            │ ← Département
└─────────────────┘

État vide:
┌─────────────────┐
│ CE - VPS 1      │
│ ═══════════════ │
│ ⚠️ Non pourvu   │ ← Alerte rouge
│                 │
└─────────────────┘
```

### Indicateur Alerte
```
🔴 Critique : Poste non pourvu, compétence invalide
🟡 Attention : Repos insuffisant, déséquilibre
🟢 OK : Toutes contraintes respectées
```

---

# 8. GÉNÉRATION DE DOCUMENTS

## 8.1 Planning Individuel PDF

Reproduire le format du document Word de publipostage actuel.

### Structure du Document

```
┌────────────────────────────────────────────────────────────────┐
│                                                                │
│  AFFECTATION POUR **[NOM] [Prénom] Dept [XX]**                │
│                                                                │
│  ══════════════════════════════════════════════════════════   │
│                                                                │
│  [NUITS]                                                       │
│  MER : [affectation ou -]                                      │
│  JEU : [affectation ou -]                                      │
│  VEN : [affectation ou -]                                      │
│  SAM : [affectation ou -]                                      │
│  DIM : [affectation ou -]                                      │
│                                                                │
│  [LOGISTIQUE]                                                  │
│  MER : [affectation]                                           │
│  JEU : [affectation]                                           │
│  ...                                                           │
│                                                                │
│  [KARRIKALDI]                                                  │
│  JEU : [affectation]                                           │
│  ...                                                           │
│                                                                │
│  [JOURNEE DES ENFANTS]                                         │
│  JEU : [affectation]                                           │
│                                                                │
│  [COURSES DE VACHES]                                           │
│  JEU (16h) : [affectation ou -]                                │
│  VEN (16h) : [affectation ou -]                                │
│  SAM (10h) : [affectation ou -]                                │
│  SAM (16h30) : [affectation ou -]                              │
│                                                                │
│  [REVEIL DU ROI LEON]                                          │
│  JEU : [affectation]                                           │
│  ...                                                           │
│                                                                │
│  [JOUR I.U.T]                                                  │
│  MER (15h30) : [affectation]                                   │
│  VEN (12h30) : [affectation]                                   │
│  ...                                                           │
│                                                                │
│  [DEFILE OFFICIEL]                                             │
│  DIM : [affectation]                                           │
│                                                                │
│  [OUVERTURE DES FETES]                                         │
│  MER : [affectation]                                           │
│                                                                │
│  ══════════════════════════════════════════════════════════   │
│                                                                │
│  [CHEFS DE DISPOSITIF] (Indicatif radio : CHARLY 64) :         │
│  Numéro de téléphone d'astreinte : 07.66.24.16.41              │
│  (Indisponible de 7h à 10h30)                                  │
│                                                                │
│  [LES REPAS :]                                                 │
│  Tous les repas sont servis au réfectoire du Lycée :           │
│  12h/14h et 18h30/19h45.                                       │
│                                                                │
│  [CONSIGNES DPS en journée]                                    │
│  Récupérer auprès du Chef de Dispositif :                      │
│  - Le matériel nécessaire                                      │
│  - Un portatif radio                                           │
│  - Une tablette ARGOS                                          │
│  ...                                                           │
│                                                                │
│  [DEPART DU SOIR]                                              │
│  Le départ pour les DPS de nuit se fera à 19h45.               │
│                                                                │
└────────────────────────────────────────────────────────────────┘
```

### Options d'Export
- Export individuel (1 bénévole)
- Export groupé par département
- Export total (tous les bénévoles)

## 8.2 Récapitulatif Département PDF

### Structure
```
┌────────────────────────────────────────────────────────────────┐
│  RÉCAPITULATIF DÉPARTEMENT [XX] - [Nom]                        │
│  Fêtes de Bayonne 2025                                         │
│                                                                │
│  ══════════════════════════════════════════════════════════   │
│                                                                │
│  EFFECTIFS                                                     │
│  ─────────                                                     │
│  Nombre de bénévoles : [N]                                     │
│  Chef de détachement : [Nom]                                   │
│                                                                │
│  HEURES                                                        │
│  ──────                                                        │
│  Total heures IS : [XXX] h                                     │
│  Montant (à 4€/h) : [XXX] €                                    │
│                                                                │
│  VÉHICULES                                                     │
│  ─────────                                                     │
│  VPS : [N] jours × 290€ = [XXX] €                              │
│  VTP : [N] jours × 100€ = [XXX] €                              │
│  VL  : [N] jours × 75€  = [XXX] €                              │
│  Total véhicules : [XXX] €                                     │
│                                                                │
│  KILOMÉTRAGE                                                   │
│  ───────────                                                   │
│  KM aller : [XXX] km                                           │
│  KM locaux : [XXX] km                                          │
│  Total KM : [XXX] km × 0.50€ = [XXX] €                         │
│                                                                │
│  ══════════════════════════════════════════════════════════   │
│  TOTAL REMBOURSEMENT : [XXXX] €                                │
│  ══════════════════════════════════════════════════════════   │
│                                                                │
│  DÉTAIL PAR BÉNÉVOLE                                           │
│  ┌──────────────────┬───────┬────────┬─────────┐               │
│  │ Nom Prénom       │ Nuits │ Jours  │ Total H │               │
│  ├──────────────────┼───────┼────────┼─────────┤               │
│  │ DUPONT Jean      │ 4     │ 2      │ 52h     │               │
│  │ MARTIN Marie     │ 3     │ 1      │ 41h     │               │
│  │ ...              │ ...   │ ...    │ ...     │               │
│  └──────────────────┴───────┴────────┴─────────┘               │
└────────────────────────────────────────────────────────────────┘
```

## 8.3 Planning Global PDF

Export du planning complet (nuits ou jours) au format PDF/Excel.

---

# 9. SÉCURITÉ ET AUTHENTIFICATION

## 9.1 Rôles et Permissions

| Fonctionnalité | Admin | Adjoint | Lecteur |
|----------------|-------|---------|---------|
| Voir dashboard | ✅ | ✅ | ✅ |
| Voir planning | ✅ | ✅ | ✅ |
| Voir bénévoles | ✅ | ✅ | ✅ |
| Modifier affectations | ✅ | ✅ | ❌ |
| Créer/modifier DPS | ✅ | ✅ | ❌ |
| Créer/modifier bénévoles | ✅ | ✅ | ❌ |
| Valider inscriptions | ✅ | ✅ | ❌ |
| Exporter PDF | ✅ | ✅ | ✅ |
| Gérer utilisateurs | ✅ | ❌ | ❌ |
| Gérer éditions | ✅ | ❌ | ❌ |
| Modifier paramètres | ✅ | ❌ | ❌ |

## 9.2 Authentification

- Login par email + mot de passe
- Hashage bcrypt des mots de passe
- Session JWT avec expiration (24h)
- Refresh token pour renouvellement
- Déconnexion automatique après inactivité

## 9.3 Formulaire Public d'Inscription

- Accessible sans authentification
- Protection CSRF
- Rate limiting (max 10 soumissions/heure/IP)
- Validation captcha recommandée

---

# 10. DONNÉES DE RÉFÉRENCE

## 10.1 Liste des Départements (Exemple)

```json
[
  {"code": "64", "nom": "Pyrénées-Atlantiques", "km_aller": 0},
  {"code": "25", "nom": "Doubs", "km_aller": 915},
  {"code": "26", "nom": "Drôme", "km_aller": 728},
  {"code": "31", "nom": "Haute-Garonne", "km_aller": 300},
  {"code": "44", "nom": "Loire-Atlantique", "km_aller": 532},
  {"code": "49", "nom": "Maine-et-Loire", "km_aller": 589},
  {"code": "52", "nom": "Haute-Marne", "km_aller": 939},
  {"code": "57", "nom": "Moselle", "km_aller": 1109},
  {"code": "58", "nom": "Nièvre", "km_aller": 715},
  {"code": "69", "nom": "Rhône", "km_aller": 736},
  {"code": "77", "nom": "Seine-et-Marne", "km_aller": 784},
  {"code": "81", "nom": "Tarn", "km_aller": 379},
  {"code": "82", "nom": "Tarn-et-Garonne", "km_aller": 348},
  {"code": "85", "nom": "Vendée", "km_aller": 479},
  {"code": "87", "nom": "Haute-Vienne", "km_aller": 406}
]
```

## 10.2 Liste des Compétences

```json
[
  {"code": "CDD", "libelle": "Chef de Dispositif", "niveau": 1, "type": "operationnel"},
  {"code": "CS", "libelle": "Chef de Secteur", "niveau": 2, "type": "operationnel"},
  {"code": "CP", "libelle": "Chef de Poste", "niveau": 3, "type": "operationnel"},
  {"code": "CE", "libelle": "Chef d'Équipe", "niveau": 4, "type": "operationnel"},
  {"code": "PSE2", "libelle": "Équipier Secouriste", "niveau": 5, "type": "operationnel"},
  {"code": "PSE1", "libelle": "Secouriste", "niveau": 6, "type": "operationnel"},
  {"code": "LAT", "libelle": "Logisticien", "niveau": null, "type": "specialite"},
  {"code": "OPC", "libelle": "Opérateur PC", "niveau": null, "type": "specialite"},
  {"code": "Com", "libelle": "Photos/Vidéos Communication", "niveau": null, "type": "specialite"},
  {"code": "IDE", "libelle": "Infirmier Diplômé d'État", "niveau": null, "type": "medical"},
  {"code": "Méd", "libelle": "Médecin", "niveau": null, "type": "medical"},
  {"code": "AEP1", "libelle": "Aide et Écoute Psychologique N1", "niveau": null, "type": "specialite"},
  {"code": "AEP2", "libelle": "Aide et Écoute Psychologique N2", "niveau": null, "type": "specialite"},
  {"code": "P.VPS", "libelle": "Permis VPS", "niveau": null, "type": "permis"},
  {"code": "PES", "libelle": "Pilotage Embarcation de Sauvetage", "niveau": null, "type": "permis"},
  {"code": "BNSSA", "libelle": "Brevet National Sécurité Sauvetage Aquatique", "niveau": null, "type": "diplome"}
]
```

## 10.3 Véhicules du 64 (Indicatifs fixes)

```json
[
  {"indicatif": "RHUNE", "type": "VPSP", "departement": "64"},
  {"indicatif": "IPARLA", "type": "VPSP", "departement": "64"},
  {"indicatif": "AYOUS", "type": "VPSP", "departement": "64"},
  {"indicatif": "OSSAU", "type": "VPSP", "departement": "64"},
  {"indicatif": "ASPE", "type": "VPSP", "departement": "64"}
]
```

## 10.4 Tarifs 2025 (Paramétrable)

```json
{
  "tarif_heure_is": 4.00,
  "tarif_jour_vps": 290.00,
  "tarif_jour_vtp": 100.00,
  "tarif_jour_vl": 75.00,
  "tarif_km": 0.50,
  "km_locaux_vps_jour": 40,
  "km_locaux_vtp_jour": 10
}
```

## 10.5 Durées Forfaitaires par Type de DPS

```json
{
  "NUIT": 11,
  "JOUR_STANDARD": 8,
  "LOGISTIQUE_JOUR": 10,
  "JOURNEE_ENFANTS": 8,
  "KARRIKALDI": 5,
  "COURSES_VACHES": 4,
  "DEFILE": 3,
  "OUVERTURE": 3,
  "ROI_LEON": 2
}
```

---

# ANNEXES

## A. Fichiers Source de Référence

Les fichiers Excel actuels sont fournis comme référence :
1. `rapports_effectifs_2025_3.xlsx` - Base de données bénévoles et calculs
2. `PLANNING_2025.xlsx` - Planning visuel
3. `affectation_individuelle.docx` - Modèle publipostage

## B. Formulaire JotForm Actuel

Le PDF `APC_69.pdf` illustre le formulaire d'inscription actuel des renforts.

## C. Informations Déploiement

- **URL:** https://www.myprotec.org/fdb
- **Hébergement:** Serveur web compatible PHP/Node.js
- **Base de données:** PostgreSQL ou MySQL
- **SSL:** Certificat Let's Encrypt

---

**Document rédigé le:** Décembre 2025  
**Version:** 1.0  
**Auteur:** Claude (Assistant IA Anthropic)  
**Pour:** Alban DAVANCAZE, Président PC64
