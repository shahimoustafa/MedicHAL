# 🩺 Santé Connect — API de prise de rendez-vous médicaux

![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4) ![PHPUnit 13](https://img.shields.io/badge/PHPUnit-13-blue) ![23 tests](https://img.shields.io/badge/Tests-23%20valid%C3%A9s-brightgreen) ![OpenAPI 3.0.3](https://img.shields.io/badge/OpenAPI-3.0.3-orange)

**Santé Connect (MedicHAL)** permet à une clinique de publier les horaires de ses praticiens et de gérer les rendez-vous de ses patients. Cette reprise, réalisée dans le cadre du module *Initiation au code legacy* de l’ESGI, ajoute le contrôle des agendas iCal et retire le module documentaire.

---

## 🌟 Fonctionnalités Principales

- **Gestion des Professionnels de Santé (Praticiens)** :
  - Profil complet : coordonnées, spécialité médicale, numéro RPPS, tarif de consultation, durée unitaire des créneaux.
  - Recherche multicritère : filtrage par spécialité, ville et mot-clé.
- **Gestion des Plages de Travail & Disponibilités** :
  - Configuration des horaires hebdomadaires récurrents (matin/après-midi).
  - Définition d'exceptions et de jours de congés/indisponibilités pour une date donnée.
- **Moteur Algorithmique de Calcul des Créneaux Libres (`SlotCalculatorService`)** :
  - Génération dynamique des créneaux réservables selon la durée de consultation configurée.
  - Exclusion automatique des heures passées.
  - Exclusion des créneaux déjà occupés par des rendez-vous confirmés ou en attente.
  - Exclusion des congés et indisponibilités du praticien.
- **Gestion des Dossiers Patients** :
  - Création, mise à jour, recherche de patients et historique des consultations.
- **Prise & Cycle de Vie des Rendez-vous** :
  - Réservation instantanée avec contrôle d'intégrité strict (détection et prévention des doubles réservations pour le praticien ET pour le patient).
  - Modification et report de créneau avec re-vérification de disponibilité en temps réel.
  - Annulation avec motif obligatoire (libérant immédiatement le créneau pour d'autres patients).
  - Statuts gérés : `CONFIRMED`, `PENDING`, `CANCELLED`, `COMPLETED`, `NO_SHOW`.
- **Vérification iCal** — À la réservation et au report, le calendrier personnel du praticien est consulté avant l’enregistrement du rendez-vous.
- **Documentation OpenAPI 3.0 & Swagger UI Intégrée** :
  - Interface interactive accessible directement sur `http://localhost:8000/docs` ou `/`.
  - Schéma JSON complet disponible sur `/openapi.json`.
- **Persistance Autonome & Zéro Dépendance Lourde** :
  - Stockage des dossiers et des rendez-vous dans **data/database.json**.

---

## 🏗️ Architecture du Projet

Le domaine porte les règles de disponibilité. Les services applicatifs orchestrent les réservations. L’infrastructure relie les routes HTTP aux services et au stockage JSON.

```text
├── bin/
│   ├── console.php                # Outil CLI pour administrer l'API
│   └── seed.php                   # Script de peuplement de données de test
├── data/
│   └── database.json              # Stockage de données persistant
├── public/
│   └── index.php                  # Point d'entrée web (Front Controller)
├── src/
│   ├── Application/
│   │   ├── DTO/                   # Objets de transfert de données avec validation
│   │   │   ├── CreateAppointmentDTO.php
│   │   │   ├── CreatePatientDTO.php
│   │   │   ├── CreatePractitionerDTO.php
│   │   │   ├── RescheduleAppointmentDTO.php
│   │   │   ├── SetAvailabilityDTO.php
│   │   │   └── ...
│   │   └── Service/               # Services applicatifs
│   │       ├── AppointmentService.php
│   │       ├── IcalCalendarAvailabilityChecker.php  # Charge la source iCal
│   │       ├── IcalEventReader.php                  # Interprète les événements
│   │       ├── AvailabilityService.php
│   │       ├── PatientService.php
│   │       └── PractitionerService.php
│   ├── Domain/
│   │   ├── Exception/             # Exceptions métier (Conflict, NotFound, Validation)
│   │   ├── Model/                 # Entités, Value Objects & Enums
│   │   │   ├── Appointment.php
│   │   │   ├── AppointmentStatus.php
│   │   │   ├── Availability.php
│   │   │   ├── Patient.php
│   │   │   ├── Practitioner.php
│   │   │   ├── Speciality.php
│   │   │   └── TimeSlot.php
│   │   ├── Repository/            # Interfaces des dépôts (Contrats)
│   │   └── Service/               # Moteur algorithmique de créneaux (SlotCalculatorService)
│   └── Infrastructure/
│       ├── Container/             # Conteneur d'injection de dépendances
│       ├── Controller/            # Contrôleurs HTTP REST & OpenAPI
│       ├── Http/                  # Request, Response, Router, Gestion des erreurs & CORS
│       └── Persistence/           # Implémentations des Repositories (JSON)
├── tests/
│   ├── Characterization/          # Parcours enregistrés et références JSON
│   ├── Support/                   # Construction des scénarios de réservation
│   ├── Unit/                      # Tests isolés du lecteur iCal
│   ├── Integration/               # Tests d'intégration API de bout en bout
│   └── run_tests.php              # Exécuteur de tests automatisé
├── composer.json
└── README.md
```

---

## 🚀 Démarrage rapide

Depuis la racine du projet, avec **PHP 8.4** et l’extension **mbstring** activée, lancer le serveur. Les dépendances PHP sont fournies dans `vendor/`. Si ce dossier est absent, exécuter `composer install`.

```sh
php -S 127.0.0.1:8000 -t public public/index.php
```

Ouvrir [la documentation interactive](http://127.0.0.1:8000/docs) pour envoyer des requêtes. [L’état du service](http://127.0.0.1:8000/api/health) permet de vérifier que l’API répond.

### Essayer une réservation

1. Si la base est vide, exécuter `php bin/seed.php` dans un second terminal pour charger les données de démonstration. **Cette commande remplace le contenu de `data/database.json`.**
2. Dans la documentation interactive, appeler `GET /api/practitioners/{id}/slots` avec le praticien de démonstration `pract-101` et une date ouvrée future. Copier l’heure de début d’un créneau retourné.
3. Appeler `POST /api/appointments` avec `practitioner_id` égal à `pract-101`, `patient_id` égal à `pat-201`, le `start_time` copié et la durée du créneau dans `duration_minutes`. Une réponse **201** contient le rendez-vous créé. Une seconde réservation sur le même créneau renvoie **409**.
4. Utiliser l’identifiant retourné pour reporter ou annuler le rendez-vous via `PATCH /api/appointments/{id}/reschedule` ou `PATCH /api/appointments/{id}/cancel`.

---

## 📅 Configurer l’agenda iCal

La variable d’environnement `ICAL_CALENDARS_JSON` associe chaque identifiant de praticien à un fichier iCalendar local ou à une URL HTTPS. Exemple PowerShell à exécuter **avant de démarrer le serveur**, après avoir placé l’agenda au chemin indiqué :

```powershell
$env:ICAL_CALENDARS_JSON = '{"pract-101":"C:/agendas/medecin.ics"}'
```

La liste des créneaux reflète le planning interne. Le contrôle iCal intervient à la réservation et au report.

Un événement de 10 h à 10 h 30 bloque une consultation de 10 h 15 à 10 h 45. Un événement qui finit à 10 h laisse libre la consultation qui commence à 10 h. Le contrôle a lieu lors de la création et du report. Si un report est refusé, le rendez-vous garde son horaire initial.

| Situation | Comportement |
|---|---|
| Aucun agenda associé au praticien | Les règles habituelles de disponibilité s’appliquent. |
| Un événement occupe tout ou partie du créneau | La réservation ou le report est refusé avec le statut 409. |
| Agenda inaccessible, date invalide ou fuseau inconnu | L’API renvoie 500 avant l’enregistrement. |
| `RRULE` quotidienne ou hebdomadaire (`INTERVAL`, `COUNT`, `UNTIL`, `BYDAY`) | Les occurrences qui chevauchent la réservation bloquent celle-ci ; les autres la laissent libre. |
| `RDATE`, `EXRULE`, `RECURRENCE-ID`, `DURATION` ou règle non gérée | Le lecteur refuse ce format et renvoie 500 avant enregistrement. |
Le lecteur gère les dates UTC, les fuseaux `TZID` reconnus par PHP et les événements sur une journée entière.

---

## 🧪 Tests et reprise du code legacy

```sh
php vendor/bin/phpunit
```

La suite complète du second rendu comprend **23 tests et 77 assertions**. Les tests de parcours utilisent une base en mémoire. Ils peuvent être lancés sans démarrer le serveur ni charger les données de démonstration.

### Tests de caractérisation

Pour rejouer uniquement les comportements relevés sur l’application avant le nettoyage :

```sh
php vendor/bin/phpunit --filter GoldenMaster
```

Les résultats de référence sont conservés dans deux fichiers JSON. [booking.json](tests/Characterization/booking.json) décrit les créneaux disponibles avant et après réservation, le refus d’un doublon, le report et la libération du créneau après annulation. [clinical-records.json](tests/Characterization/clinical-records.json) décrit la relecture d’un rendez-vous terminé et la suppression d’un dossier sans effet sur un autre patient ou praticien.

### Retrait documentaire et tests iCal

Les sept routes de gestion documentaire ont été retirées, ainsi que leur contrôleur, leur service, leurs modèles et leur dépôt. Les parcours patients, praticiens et rendez-vous qui dépendaient du module ont été découplés. [DocumentRetirementTest.php](tests/Integration/DocumentRetirementTest.php) vérifie que les sept anciennes routes répondent 404.

Les [tests unitaires du lecteur iCal](tests/Unit/IcalCalendarAvailabilityCheckerTest.php) vérifient notamment les fuseaux et les erreurs de lecture. Les [tests de réservation](tests/Integration/CalendarBookingTest.php) passent par l’API et contrôlent également l’état enregistré après un refus.

---

## 📋 Référence Complète des Endpoints REST

Format d'échange standard : **JSON (`Content-Type: application/json`)**.

### 🩺 1. Système & Documentation
| Méthode | Route | Description |
| :--- | :--- | :--- |
| `GET` | `/` ou `/docs` | Documentation interactive Swagger UI |
| `GET` | `/openapi.json` | Spécification OpenAPI 3.0 au format JSON |
| `GET` | `/api/health` | Diagnostic de santé de l'API et métriques |

---

### 👨‍⚕️ 2. Professionnels de Santé (Praticiens)
| Méthode | Route | Description | Paramètres / Body |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/specialities` | Liste des spécialités médicales disponibles | - |
| `GET` | `/api/practitioners` | Rechercher des praticiens | `?speciality=Cardiologue&city=Paris&search=Martin` |
| `POST` | `/api/practitioners` | Créer un nouveau praticien | `{ "first_name": "Sophie", "last_name": "Martin", "email": "...", "phone": "...", "speciality": "Médecin généraliste", "address": "...", "city": "Paris", "zip_code": "75001", "consultation_fee": 26.5, "slot_duration_minutes": 30 }` |
| `GET` | `/api/practitioners/{id}` | Obtenir les détails d'un praticien | - |
| `PUT` | `/api/practitioners/{id}` | Modifier les informations d'un praticien | `{ "consultation_fee": 30.0, "city": "Paris" }` |
| `DELETE` | `/api/practitioners/{id}` | Supprimer un praticien | - |

---

### 📅 3. Plages Horaires & Calcul des Créneaux Disponibles
| Méthode | Route | Description | Paramètres / Body |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/practitioners/{id}/availabilities` | Consulter les plages de travail hebdomadaires | - |
| `POST` | `/api/practitioners/{id}/availabilities` | Configurer les plages de travail ou congés | `{ "items": [{ "day_of_week": 1, "start_time": "08:30", "end_time": "12:30", "is_recurring": true }] }` |
| `DELETE` | `/api/availabilities/{availabilityId}` | Supprimer une plage de disponibilité | - |
| `GET` | `/api/practitioners/{id}/slots` | **Calculer les créneaux libres pour réservation** | `?date=2030-10-01` ou `?start_date=2030-10-01&end_date=2030-10-08` |
| `GET` | `/api/practitioners/{id}/appointments` | Liste des rendez-vous d'un praticien | `?from=2030-10-01&to=2030-10-31&status=CONFIRMED` |

---

### 🧑 4. Patients
| Méthode | Route | Description | Paramètres / Body |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/patients` | Lister et rechercher des patients | `?search=Dupont` |
| `POST` | `/api/patients` | Créer un dossier patient | `{ "first_name": "Jean", "last_name": "Dupont", "email": "jean.dupont@email.local", "phone": "0612345678", "birth_date": "1985-06-12" }` |
| `GET` | `/api/patients/{id}` | Obtenir les détails d'un patient | - |
| `PUT` | `/api/patients/{id}` | Mettre à jour les informations du patient | `{ "phone": "0699887766" }` |
| `DELETE` | `/api/patients/{id}` | Supprimer un dossier patient | - |
| `GET` | `/api/patients/{id}/appointments` | Historique des rendez-vous du patient | `?status=CONFIRMED` |

---

### 🗓️ 5. Réservation & Gestion des Rendez-vous
| Méthode | Route | Description | Paramètres / Body |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/appointments` | **Réserver un rendez-vous** | `{ "practitioner_id": "pract-101", "patient_id": "pat-201", "start_time": "2030-10-01T09:30:00", "duration_minutes": 30, "reason": "Consultation générale" }` |
| `GET` | `/api/appointments/{id}` | Détails d'un rendez-vous | - |
| `PUT` | `/api/appointments/{id}` | Modifier motif ou notes | `{ "reason": "Bilan de santé", "notes": "Apporter analyses" }` |
| `PATCH` | `/api/appointments/{id}/reschedule` | **Reporter le rendez-vous** | `{ "start_time": "2030-10-02T14:00:00", "reason": "Changement planning patient" }` |
| `PATCH` | `/api/appointments/{id}/cancel` | **Annuler le rendez-vous** | `{ "reason": "Empêchement imprévu" }` |
| `PATCH` | `/api/appointments/{id}/complete` | Marquer comme terminé | - |
| `PATCH` | `/api/appointments/{id}/no-show` | Déclarer une absence patient (No-show) | - |

---

## 💡 Exemples Concrets d'Utilisation avec `curl`

Les commandes utilisent la syntaxe Bash et les identifiants du jeu de démonstration. Choisir une journée ouvrée future et reprendre une heure de début retournée par l’API.

### 1. Consulter les créneaux disponibles d'un médecin
```bash
curl -X GET "http://127.0.0.1:8000/api/practitioners/pract-101/slots?date=2030-10-01"
```

**Exemple de réponse (200 OK) :**
```json
{
  "success": true,
  "data": {
    "practitioner_id": "pract-101",
    "period": {
      "start_date": "2030-10-01",
      "end_date": "2030-10-01"
    },
    "slots": {
      "2030-10-01": [
        {
          "start_time": "2030-10-01T08:30:00+02:00",
          "end_time": "2030-10-01T09:00:00+02:00",
          "duration_minutes": 30
        },
        {
          "start_time": "2030-10-01T09:00:00+02:00",
          "end_time": "2030-10-01T09:30:00+02:00",
          "duration_minutes": 30
        }
      ]
    }
  }
}
```

### 2. Réserver un créneau
```bash
curl -X POST "http://127.0.0.1:8000/api/appointments" \
     -H "Content-Type: application/json" \
     -d '{
       "practitioner_id": "pract-101",
       "patient_id": "pat-201",
       "start_time": "2030-10-01T09:00:00",
       "duration_minutes": 30,
       "reason": "Consultation de suivi tensionnel"
     }'
```

**Extrait de réponse (201 Created)**
```json
{
  "success": true,
  "data": {
    "id": "apt-a1b2c3d4",
    "practitioner_id": "pract-101",
    "patient_id": "pat-201",
    "start_time": "2030-10-01T09:00:00+02:00",
    "end_time": "2030-10-01T09:30:00+02:00",
    "duration_minutes": 30,
    "status": "CONFIRMED",
    "reason": "Consultation de suivi tensionnel",
    "notes": null,
    "cancellation_reason": null,
    "created_at": "2030-09-27T21:15:00+02:00",
    "updated_at": "2030-09-27T21:15:00+02:00"
  }
}
```

### 3. Tenter une réservation en conflit (Double réservation)
Si un autre patient tente de réserver le même créneau :
```json
{
  "success": false,
  "error": {
    "code": 409,
    "message": "Le praticien (ID: pract-101) a déjà un rendez-vous planifié sur le créneau du 22/09/2026 09:00."
  }
}
```

---

## 🛠️ Outil CLI d'Administration

Le projet inclut l'utilitaire `bin/console.php` pour administrer l'application en ligne de commande :

```bash
# Afficher un aide-mémoire des routes HTTP
php bin/console.php routes

# Vérifier la santé du service
php bin/console.php health

# Réinitialiser la base de données de démonstration
php bin/console.php seed
```
