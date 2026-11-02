Mini-projets SOA et services web

# Sujet 2 : Gestion d'étudiants et de notes

### Contexte
Le service de scolarité veut centraliser les étudiants, les matières et les notes, avec calcul automatique des moyennes.

### Objectifs pédagogiques
* Définir un contrat de service précis
* Valider les données entrantes
* Exposer des calculs métier à travers un service

### Services à réaliser

| Service | Rôle | Exemples d'endpoints |
| :--- | :--- | :--- |
| **Étudiants** | Dossiers des étudiants | GET/POST/PUT/DELETE /etudiants |
| **Matières** | Intitulé, coefficient, enseignant | GET/POST /matieres |
| **Notes et moyennes** | Saisie et calculs | POST /notes, GET /etudiants/{id}/notes, GET /etudiants/{id}/moyenne |

### Modèle de données minimal
* **Étudiant :** id, nom, prénom, classe, email
* **Matière :** id, intitulé, coefficient
* **Note :** id, idEtudiant, idMatiere, valeur, type (DS, examen, TP)

### Règles de gestion
* Une note doit être comprise entre 0 et 20, sinon le service refuse avec un message clair (code 400).
* La moyenne générale est une moyenne pondérée par les coefficients.
* Le service indique la mention (passable, assez bien, bien, très bien) et le statut (admis ou ajourné).

### Validation des données
C'est le cœur pédagogique du sujet : formats d'email, champs obligatoires, doublons, existence de l'étudiant et de la matière avant d'enregistrer une note.

### Extensions possibles

> **Pour aller plus loin**
> Classement de la classe, moyenne par matière, export en CSV, bulletin au format JSON ou PDF.

---