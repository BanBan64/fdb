# Application de Gestion des Plannings DPS - Fêtes de Bayonne

## 📋 Résumé du Projet

Application web pour la **Protection Civile des Pyrénées Atlantiques (PC64)** permettant de gérer les plannings de bénévoles pendant les Fêtes de Bayonne (5 jours et 5 nuits de DPS).

### URL de déploiement
```
https://www.myprotec.org/fdb
```

## 🎯 Objectifs Principaux

1. **Remplacer le système Excel/Word actuel** par une application web moderne
2. **Gérer 150+ bénévoles** de multiples départements français
3. **Créer/modifier/supprimer des DPS** avec leurs postes et compétences requises
4. **Planifier les affectations** avec drag & drop et vérifications automatiques
5. **Générer les documents PDF** (plannings individuels, récapitulatifs)

## 🏗️ Architecture Recommandée

### Option 1 : Stack JavaScript
- **Frontend:** React 18+ avec Tailwind CSS
- **Backend:** Node.js + Express/Fastify
- **BDD:** PostgreSQL
- **PDF:** Puppeteer

### Option 2 : Stack PHP
- **Frontend:** Vue.js 3 ou Blade + Alpine.js
- **Backend:** Laravel 11+
- **BDD:** PostgreSQL ou MySQL
- **PDF:** DomPDF

## 📁 Structure des Fichiers

```
specs/
├── README.md                    # Ce fichier
├── SPECIFICATION_COMPLETE.md    # Spécifications détaillées (le document principal)
├── database_schema.sql          # Script SQL de création des tables
└── sample_data.json             # Données d'exemple pour les tests
```

## 🔑 Fonctionnalités Clés

### Gestion des DPS (CRUD complet)
- Créer des DPS (nuits, jours) avec postes et compétences requises
- Modifier horaires, lieux, contraintes (mineurs autorisés, etc.)
- Dupliquer des DPS vers d'autres dates
- Supprimer avec cascade

### Gestion des Bénévoles
- CRUD complet avec compétences multiples
- Import depuis Excel/CSV
- Calcul automatique âge/mineur
- Filtrage par département, compétence, disponibilité

### Interface de Planification
- Drag & drop pour affecter les bénévoles
- Vérification temps réel des contraintes
- Alertes visuelles (compétences, repos, postes vides)
- Vue par DPS et vue par bénévole

### Formulaire d'Inscription Public
- Remplace JotForm actuel
- Inscription des départements en renfort
- Validation par admin

### Génération PDF
- Plannings individuels (format publipostage actuel)
- Récapitulatifs par département
- Calcul automatique heures et remboursements

### Multi-utilisateurs
- Admin : tous droits
- Adjoint : lecture + modification plannings
- Lecteur : consultation seule

## ⚠️ Règles Métier Importantes

1. **Hiérarchie des compétences:** CDD > CS > CP > CE > PSE2 > PSE1
   - Un bénévole peut occuper un poste de niveau inférieur ou égal

2. **Mineurs (< 18 ans):** Interdits sur les DPS de nuit par défaut

3. **Chauffeurs VPS:** Doivent obligatoirement avoir le permis P.VPS

4. **Arène courses de vaches:** Seuls les volontaires VAC peuvent y être affectés

5. **Repos recommandé:** 6h minimum entre DPS (avertissement, pas de blocage)

## 📖 Documentation

Le fichier `SPECIFICATION_COMPLETE.md` contient :
- Modèle de données complet avec relations
- Scripts SQL de création des tables
- Description détaillée de chaque fonctionnalité
- Maquettes des interfaces utilisateur
- Règles métier et validations
- Données de référence (départements, compétences, tarifs)

## 🚀 Pour Commencer

1. Lire `SPECIFICATION_COMPLETE.md` en entier
2. Créer la base de données avec `database_schema.sql`
3. Charger les données de test avec `sample_data.json`
4. Développer en commençant par :
   - Authentification et rôles
   - CRUD des bénévoles et compétences
   - CRUD des DPS et postes
   - Interface de planification
   - Génération PDF

## 📞 Contact

**Client:** Alban DAVANCAZE  
**Organisation:** Protection Civile des Pyrénées Atlantiques (PC64)
