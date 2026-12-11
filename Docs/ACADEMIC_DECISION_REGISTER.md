# Registre des décisions académiques et de gouvernance

État au 2026-12-08 (stabilisation : aucune décision institutionnelle nouvelle ; les classes de preuve sont inchangées, l'arrêté du 7 juillet 2023 reste **non lu**). Ce registre complète `ACADEMIC_SUBJECTS_PENDING_DECISIONS.md` (questions ouvertes, numérotation D01–D17) et `ACADEMIC_DECISIONS_RESOLVED.md`. Il ne crée **aucune règle universitaire** : il indique ce que l'application impose, ce qu'elle rend configurable, et ce qui reste à décider par l'établissement.

## Classes de source

| Classe | Signification | Effet dans l'application |
|---|---|---|
| **A** | Texte officiel lu intégralement à une source officielle (JORT, ministère, fiches officielles de l'établissement présentes dans le dépôt). | Peut être appliqué tel quel. |
| **B** | Texte officiel lu intégralement dans une reproduction non officielle (site tiers). | À confirmer sur la source officielle avant toute application normative. |
| **C** | Texte officiel identifié mais **non lu** (seulement un résumé ou un titre). | Jamais appliqué ; sert à orienter la décision. |
| **D** | Exigence du projet (cahier des charges, sujet). | Valeur de projet, jamais présentée comme officielle. |
| **E** | Recommandation technique ou de gouvernance de l'équipe de développement. | Exige une approbation de l'établissement pour les règles académiques ; appliquée directement pour la sécurité et l'intégrité. |

## Sources consultées

| Référence | Classe | Contenu utilisé | Limite |
|---|---|---|---|
| Décret n° 2008-3123 du 22 septembre 2008 (cadre général du régime des études et conditions d'obtention du diplôme national de licence, système LMD), JORT n° 79 du 30/09/2008 — lu via https://suptech.tn/decret-2008-3123-licence-lmd/ ; source officielle annoncée : https://www.mes.tn/image.php?id=14652 | B | Art. 5 : licence = 180 crédits sur six semestres ; un semestre comporte cinq à six UE totalisant 30 crédits. Art. 13 : un arrêté du ministre fixe pour chaque licence le régime des études et des examens (liste des UE, crédits, coefficients, modes d'évaluation). Art. 19 : une UE comporte de un à quatre éléments constitutifs. | Lecture sur un site tiers : le texte officiel (mes.tn) n'a pas pu être ouvert (erreur TLS). |
| Même décret, articles sur la capitalisation et le passage (cités en résumé : UE capitalisée à partir de 10/20 ; passage par moyenne annuelle ≥ 10 avec compensation entre unités) | C | Aucun. | **Non lus intégralement** : numéros d'articles et conditions exactes non vérifiés. Rien n'a été codé à partir de ces résumés. |
| Décret Présidentiel n° 2022-631 du 14 juillet 2022 (cadre général du régime des études et conditions d'obtention du diplôme national de licence), JORT n° 80 de 2022 — lu intégralement via une reproduction de suptech.tn ; il abroge progressivement le décret 2008-3123 | B | Art. 16 : unités optionnelles choisies sur une liste de l'établissement, crédits fixés par arrêté. Art. 19 : une UE vaut de 4 à 7 crédits. Art. 23 : la capitalisation d'une UE emporte celle de ses crédits. Art. 25 : session de rattrapage pour les seuls éléments des unités non obtenues ; l'étudiant absent au rattrapage conserve sa note de la session principale. Art. 26 : les unités évaluées en contrôle continu seul sont exclues du rattrapage. Art. 28 : passage annuel par validation de toutes les UE (≥ 10) ou par compensation annuelle (moyenne ≥ 10) ; passage L1→L2 avec 75 % des crédits (45), L2→L3 avec 75 % des crédits de L2. | Reproduction non officielle : **chaque règle n'est offerte que comme option d'une version de règles**, jamais appliquée par défaut. Applicabilité à la cohorte de l'établissement (entrée en vigueur progressive) à confirmer. |
| Décret n° 2008-3123 — art. 30, 31, 34, 35 (lus intégralement sur la même reproduction) | B | Art. 31 : en cas d'absence au rattrapage, la note principale est conservée ; « la meilleure des deux notes » est retenue. Art. 34 : capitalisation d'une UE à partir de 10/20. | Régime antérieur (cohortes non concernées par le décret 2022-631) ; offert comme option `controle_effet = meilleure_note`. |
| Arrêté du 7 juillet 2023 (procédures unifiées des crédits, règles générales d'évaluation et de passage), JORT 2023-070 — https://9anoun.tn/fr/kb/jorts/jort-2023-070-79044/ ; https://www.mes.tn/image.php?id=19281 | C | Aucun. | Texte **toujours non lu** au 2026-12-07 (9anoun.tn : 502 ; mes.tn et fdsf.rnu.tn : TLS ; iort.gov.tn : connexion refusée ; copie d'établissement : 404). Seuls des extraits indiquent « une session unique de rattrapage » et l'exclusion des unités en contrôle continu. Sa lecture reste le préalable de l'approbation de toute version de règles. |
| Fiches officielles des programmes (Licence Computer Science, parcours GLSI), importées par `ImportProgrammeOfficielService` | A | UE, ECUE, crédits, coefficients, pondérations CC / examen final par ECUE (`regles_evaluation`). | Aucune formule d'agrégation, aucun seuil, aucune compensation, aucune règle d'options (voir D03, D04, D07). |
| Cahier des charges du projet (`Docs/Cahier des charges – Gestion d'étudiants et de notes.pdf`) | D | Seuils 10/12/14/16 du chemin historique (`config/scolarite.php`). | Exigence de projet, non officielle (D05). |
| https://calculi.tn/ et pages d'établissements | — | Aucun. | Sources secondaires, non retenues. |

## Gouvernance des rôles

| Rôle | Notes et feuilles | Règles académiques | Résultats |
|---|---|---|---|
| `super_admin` | aucun accès académique | aucun | aucun |
| `admin_academique` | approuve, publie, verrouille, décide les corrections (jamais les siennes), résout les écarts d'effectif | crée, modifie (brouillon), soumet, renvoie, approuve (jamais une version qu'il a créée ou soumise) | aperçu, explications, figeage (principale et contrôle), recalcul |
| `scolarite` | feuilles publiées/verrouillées seulement | aucun | aucun (consultation des étudiants par ailleurs) |
| `coordinateur` | revue et renvoi des feuilles de ses programmes, historique | aucun | aperçu et explications de ses programmes, sans figeage |
| `enseignant` | saisie et soumission de ses matières, demande de correction | aucun | aucun |
| `etudiant` | ses notes publiées | aucun | ses résultats **figés** uniquement |

Circuits de progression (cette phase) :

| Rôle | Sessions de contrôle | Capitalisations | Options | Progression |
|---|---|---|---|---|
| `super_admin` | aucun | aucun | aucun | aucun |
| `admin_academique` | crée, fait avancer, inscrit et annule (motif) | propose ; approuve, rejette, révoque (jamais sa propre proposition) | configure les groupes ; valide, rejette, annule (motif) | consulte, confirme (motif si dérogation) |
| `scolarite` | inscrit et annule (motif) | propose | valide, rejette, annule (motif) | consulte, confirme |
| `coordinateur` | consulte (ses programmes) | aucun | consulte (ses programmes) | consulte (ses programmes) |
| `enseignant` | saisit les feuilles de contrôle de ses matières (même cycle de vie) | aucun | aucun | aucun |
| `etudiant` | s'inscrit ou annule, pendant la période, pour les seuls éléments éligibles | voit ses capitalisations approuvées | choisit et retire (choix en attente), pendant la période | voit sa décision confirmée et ses crédits officiels |

## Registre

Format : **mise en œuvre actuelle → problème → politique retenue → justification → conséquences techniques → classe → approbation requise**.

### D-GOV-01 — Auto-approbation des corrections de notes
- **Avant** : le décideur pouvait être le demandeur si `scolarite.notes.corrections_double_validation` était désactivé (défaut).
- **Problème** : une seule personne pouvait modifier une note publiée.
- **Politique** : séparation des tâches **fixe** — le demandeur ne décide jamais sa demande.
- **Justification** : principe des quatre yeux sur une donnée officielle ; aucune règle locale ne peut exiger l'inverse.
- **Conséquences** : contrôle dans `CorrectionNotePolicy::decider` **et** `CorrectionNoteService::decider` ; réglage supprimé de `config/scolarite.php` ; test prouvant qu'aucune configuration ne le lève.
- **Classe** : E. **Approbation** : non (sécurité). **Statut** : implémenté.

### D-GOV-02 — Visibilité de la scolarité
- **Avant** : `notes.voir` donnait accès à toutes les feuilles, y compris brouillons, soumises, renvoyées, historique et corrections en attente.
- **Politique** : moindre privilège — feuilles publiées ou verrouillées uniquement ; ni historique du circuit, ni corrections en attente, ni motifs internes.
- **Conséquences** : `FeuilleNotesPolicy::view`, `voirCircuit`, `voirCorrections` ; `FeuilleNotesService::visiblesPour` ; page `feuilles/show`.
- **Classe** : E. **Approbation** : non (sécurité) ; l'établissement peut élargir l'accès par une décision explicite. **Statut** : implémenté.

### D-GOV-03 — Effectif modifié après soumission
- **Avant** : seul l'effectif courant était contrôlé ; un étudiant changé de classe après soumission pouvait recevoir une note publiée hors contexte.
- **Politique** : instantané à la soumission (classe, inscription active) ; tout écart bloque approbation et publication jusqu'à une résolution explicite, motivée et journalisée (`retirer` ou `confirmer` si l'étudiant suit toujours le programme) ; une résolution sur feuille approuvée la renvoie en revue (revalidation).
- **Conséquences** : colonnes `saisies_notes.classe_id_soumission` / `inscription_id_soumission` (migration `2026_12_06_100300`), `FeuilleNotesService::ecarts` / `resoudreEcart`, transition `approuvee → en_revue`.
- **Classe** : E. **Approbation** : non (intégrité). **Statut** : implémenté.

### D02 — Types de note → composantes d'évaluation
- **Avant** : aucun rattachement ; aucune moyenne d'ECUE à partir des saisies.
- **Problème** : les fiches pondèrent « contrôle continu » / « examen final » ; l'application saisit DS / TP / EXAMEN.
- **Politique** : rattachement **paramétré par version de règles** (`correspondance`) ; plusieurs notes d'une composante combinées seulement si `combinaison = moyenne_des_notes` est décidé. Non décidé → ECUE « non calculable ».
- **Justification** : aucune source A/B ne fixe ce rattachement.
- **Classe** : E (mécanisme) ; valeur : à décider. **Approbation** : oui (scolarité / conseil scientifique).

### D03 — Formules d'agrégation (UE, semestre, année)
- **Politique** : moyenne pondérée exacte ; base de pondération **paramétrée** (`ponderation_ue`, `ponderation_semestre` : coefficient ou crédits ; `ponderation_annee` : semestres égaux ou crédits). Non décidé → niveau « non calculable ». Coefficient/crédit manquant → « non calculable » et signalé au diagnostic.
- **Justification** : l'art. 13 du décret (B) renvoie à l'arrêté de chaque licence ; les fiches (A) donnent coefficients et crédits mais aucune formule.
- **Classe** : B (renvoi) + E (mécanisme). **Approbation** : oui.

### D04 — Validation, compensation, absences, arrondi
- **Politique** : seuil (`seuil_validation`), compensation (`aucune | semestre | annee`), dispense (`exclure_composante` ou non décidé), arrondi (`arrondi_decimales`, `arrondi_mode`) **paramétrés**. Sans seuil ou sans règle de compensation, la décision est « non déterminée ». Absence et note manquante ne valent jamais zéro : niveau « incomplet ». Décision évaluée sur la valeur publiée (arrondie), conformément à la règle du projet.
- **Justification** : les règles de capitalisation et de passage existent probablement dans le décret de 2008 et l'arrêté de 2023 (C), mais n'ont pas été lues ; aucune valeur n'est donc proposée par défaut.
- **Classe** : C (sources non lues) + E. **Approbation** : oui ; lecture préalable de l'arrêté du 7 juillet 2023.
- **Non couvert** : rattrapage (session de contrôle), capitalisation d'UE entre années, crédits acquis — à décider.

### D05 — Mentions
- **Politique** : mentions **paramétrées** par version (`mentions` : liste seuil → libellé) ; aucune mention sans version qui les définit ; attribuées seulement à une année validée. Les seuils 10/12/14/16 du chemin historique restent une exigence de projet (D) et ne sont pas repris par défaut.
- **Classe** : D / E. **Approbation** : oui.

### D06 — Identité de la spécialité
- Hors périmètre du moteur ; inchangé (voir le document des décisions en attente).

### D07 — Unités optionnelles
- **Politique** : remplacée par D-OPT-01 à D-OPT-03 (ci-dessous). Une UE optionnelle hors de tout groupe reste « non calculable » et signalée au diagnostic.

### D08 — Contexte d'inscription
- **Politique** : la cohorte d'un programme est l'ensemble des étudiants dont la classe actuelle suit ce programme ; les notes restent attachées à l'ECUE de leur programme (une note d'un programme quitté n'entre pas dans un autre). Redoublement : décision de progression confirmée (D-PROG-01) ; capitalisation : D-CAP-01 à D-CAP-03.
- **Classe** : E. **Approbation** : oui (règles de passage et de redoublement).

### D-RULE-01 — Cycle de vie et approbation des versions de règles
- **Avant** : brouillon → approuvée par un autre compte que l'auteur ; une version incomplète pouvait être approuvée.
- **Problème** : une version incomplète produisait des résultats « non calculables » sans que l'approbateur le voie ; aucune étape de soumission ; pas de période d'application.
- **Politique** : brouillon → **soumise** (seulement si complète : `ParametresAcademiques::nonDecides()` vide) → **approuvée** par un compte qui n'est **ni l'auteur ni le soumettant** → **archivée** à l'approbation suivante. Renvoi motivé soumise → brouillon. Une seule version approuvée par année (index unique partiel, verrou sur l'année). Période d'application facultative (`applicable_du`, `applicable_au`). L'historique n'est jamais modifié.
- **Établissement à un seul administrateur** : aucune dérogation dans le code (pas de contournement `super_admin`, qui n'a aucun droit sur les règles). L'établissement désigne formellement un second approbateur : un `super_admin` lui attribue le rôle `admin_academique` via `RoleService` (journalisé) ; la page des règles signale « Second approbateur requis » tant qu'il n'en existe pas.
- **Conséquences** : `RegleAcademiqueService::soumettre/renvoyer/approuver/approbateursPossibles`, `RegleAcademiquePolicy`, statut `soumise`, colonnes `soumise_par`, `soumise_le`, `motif_renvoi`, `applicable_du`, `applicable_au`.
- **Classe** : E. **Approbation** : non (gouvernance) ; les **valeurs** restent à approuver par l'établissement.

### D-RESIT-01 — Éligibilité à la session de contrôle
- **Avant** : aucune session de contrôle.
- **Politique** : éligibilité calculée par `EligibiliteControleService` à partir des **seuls résultats officiels figés** de la session principale et du paramètre `controle_eligibilite` : `ecue_des_ue_non_validees` (décret 2022-631, art. 25) ou `ecue_sous_seuil_des_ue_non_validees`. Un semestre validé ou une UE validée n'ouvrent aucun rattrapage. Un élément sans composante `controle_composante` pondérée (contrôle continu seul) n'est pas éligible (art. 26). Règle non décidée ou résultat non figé → « indéterminée » ; jamais d'inscription dans ce cas. Aucune limite de tentatives n'est inventée.
- **Classe** : B (décret 2022-631, reproduction) ; C (arrêté 2023). **Approbation** : oui (choix de l'option dans une version de règles).

### D-RESIT-02 — Effet de la note de contrôle et absence
- **Politique** : paramètres `controle_effet` (`remplace` | `meilleure_note`), `controle_composante` (composante remplacée, en général l'examen final) et `controle_absence` (`note_principale_conservee` — décret 2022-631 art. 25, 2008-3123 art. 31 — ou `incomplet`). Sans décision, la note de contrôle n'est jamais appliquée.
- **Conséquences** : notes de contrôle saisies sur des **feuilles dédiées** (`feuilles_notes.session_controle_id`, même cycle de vie, effectif = inscrits) ; résultats de contrôle figés **à part** (`resultats_academiques.session = 'controle'`), le résultat principal restant actif et inchangé ; le résultat officiel affiché est celui du contrôle s'il existe.
- **Classe** : B. **Approbation** : oui.

### D-RESIT-03 — Organisation des sessions
- **Politique** : une session par programme et semestre (index unique), rattachée à la version de règles en vigueur ; préparation → inscriptions (exige des résultats principaux figés) → examens → clôturée (exige toutes les feuilles de contrôle publiées). Inscription étudiante pendant la période ; inscription ou annulation administrative motivée ; effectif figé dès que la feuille de contrôle quitte le brouillon. Tout est journalisé.
- **Classe** : E (organisation) ; C (« session unique », arrêté 2023). **Approbation** : oui (calendrier).

### D-CAP-01 — Conditions de capitalisation
- **Politique** : paramètre `capitalisation` de la version de l'**année d'origine** : `aucune`, `ue_validee` (y compris par compensation) ou `ue_validee_hors_compensation`. Non décidé → candidat affiché comme « non décidé », jamais proposable.
- **Classe** : B (décret 2022-631 art. 23 ; 2008-3123 art. 34). **Approbation** : oui.

### D-CAP-02 — Reconnaissance et équivalence
- **Politique** : aucune équivalence déduite (même code ou non). Une capitalisation est **proposée** (motif obligatoire, UE cible du programme actuel désignée explicitement, différences de code, crédits et coefficient journalisées), puis **approuvée ou rejetée par un autre compte**, et peut être **révoquée** (motif). Le contexte d'origine (année, code, intitulé, crédits, coefficient, moyenne exacte, résultat source) est copié et conservé. Une UE source ou cible ne fait l'objet que d'une capitalisation active (index uniques partiels).
- **Conséquences** : le moteur valide l'UE cible avec la moyenne d'origine et l'explique ; chaque décision signale les résultats figés concernés « à recalculer ».
- **Classe** : E. **Approbation** : oui (politique d'équivalence entre maquettes).

### D-CAP-03 — Validité dans le temps
- **Politique** : aucune durée de validité n'est codée (aucune source lue) ; une révocation explicite est le seul moyen de retirer une capitalisation.
- **Classe** : E. **Approbation** : oui.

### D-OPT-01 — Groupes d'options
- **Politique** : un groupe réunit des UE optionnelles d'un même programme et semestre, avec un **nombre exact** de choix et une période ; une UE appartient au plus à un groupe. Le moteur ne retient que les UE choisies et **validées** ; tant que le nombre n'est pas atteint, le semestre est « non calculable ». Aucun choix automatique.
- **Classe** : B (décret 2022-631 art. 16) + E. **Approbation** : oui (listes et nombres de choix).

### D-OPT-02 — Circuit de choix
- **Politique** : l'étudiant choisit et retire (choix en attente) pendant la période, dans son programme, sans doublon ni dépassement (verrous et index unique partiel) ; la scolarité ou l'administration valide ou rejette (motif) ; un choix validé n'est annulé que par l'administration (motif, résultats signalés « à recalculer »). Liste des choix incomplets.
- **Classe** : E. **Approbation** : non (circuit), oui (calendrier).

### D-OPT-03 — Prérequis et incompatibilités
- **Politique** : non modélisés : aucune règle n'est définie dans les sources lues. À ajouter seulement sur décision.
- **Classe** : E. **Approbation** : oui.

### D-CRED-01 — Crédits
- **Politique** : crédits des UE (jamais déduits des coefficients), lus dans les résultats officiels figés (contrôle prioritaire) : tentés, acquis, acquis par compensation (paramètre `credits_compensation` : `acquis` | `non_acquis`), capitalisés, non acquis, indéterminés, optionnels. Crédits d'UE manquants ou règle non décidée → « indéterminé ». Chaque ligne porte sa raison.
- **Classe** : B (art. 23, 28) + E. **Approbation** : oui.

### D-PROG-01 — Progression
- **Politique** : paramètre `progression` : `annee_validee` (décision annuelle officielle) ou `credits_minimum` avec `progression_credits_min` (par ex. 45 en L1 selon l'art. 28 — valeur **à saisir** par l'établissement, jamais par défaut). Statuts : admis, redoublement, contrôle en attente (inscription à une session non clôturée), décision en attente (choix d'options incomplets), indéterminé. Une évaluation n'est jamais une inscription : la décision est **confirmée** par la scolarité ou l'administration (motif obligatoire si elle diffère de l'évaluation), l'ancienne décision étant conservée.
- **Classe** : B + E. **Approbation** : oui.

### D11 — Notes historiques sans programme
- **Politique** : exclues du moteur (seules les saisies de feuilles publiées ou verrouillées sont lues) ; le chemin historique `MoyenneService` est inchangé et reste signalé comme non officiel.
- **Classe** : E. **Approbation** : non pour l'exclusion ; oui pour tout rattachement.

### Règles transverses du moteur (implémentées)
- Arithmétique exacte (`App\Support\Fraction`, rationnels entiers) : aucune valeur flottante, aucun arrondi intermédiaire ; seule la valeur publiée de chaque niveau est arrondie.
- Versions de règles par année universitaire : brouillon → soumise (complète) → approuvée (immuable, une seule par année, approbation par un compte ni auteur ni soumettant) → archivée (D-RULE-01).
- Résultats figés reproductibles : version de règles, paramètres, arbre d'explication complet, valeur exacte et valeur publiée enregistrés ; un seul résultat actif par étudiant, programme et période (index unique partiel).
- Une correction de note approuvée signale les résultats figés concernés « à recalculer » ; seul un recalcul explicite, motivé et journalisé, avec la même version de règles, les remplace (l'ancien est conservé).

## Politiques signalées (à arbitrer)
1. Le réglage `scolarite.corrections.double_validation` (corrections de **données sources**, D12) reste désactivable, contrairement aux corrections de notes : à aligner sur D-GOV-01 si l'établissement le souhaite.
2. Une UE optionnelle hors de tout groupe bloque le calcul de son semestre (D-OPT-01).
3. L'approbation d'une version de règles exige deux comptes `admin_academique` distincts (D-RULE-01) : un établissement n'en ayant qu'un doit désigner formellement un second approbateur.
4. Avec `compensation = semestre`, un semestre « validé par compensation » ne compte pas comme « validé » pour la décision annuelle (le moteur exige `validee` pour chaque semestre). Comportement existant, non modifié dans cette phase : à confirmer par l'établissement (l'art. 28 du décret 2022-631 raisonne au niveau annuel).
5. Les crédits du programme suivi après un redoublement ou un transfert ne sont pas cumulés entre programmes : seule la capitalisation explicite fait passer une UE d'un programme à l'autre.
6. **Inscription au contrôle d'un étudiant sorti du programme** (changement de classe ou transfert pendant la session) : elle n'est jamais annulée automatiquement ; la page Contrôle la signale pour une annulation explicite et motivée. Une règle automatique éventuelle relève de l'établissement.
7. **Résultats « à recalculer » et progression** : l'évaluation de progression est « indéterminée » tant qu'un résultat officiel utilisé est signalé ; une décision confirmée antérieurement reste active mais est marquée « diffère de l'évaluation ». Faut-il invalider automatiquement une décision confirmée lorsque ses résultats changent ? Décision de l'établissement (aucune invalidation automatique n'est codée).
8. **Classes de preuve** : aucune règle n'est passée en classe A dans cette phase. Le décret 2022-631 reste en classe B (reproduction non officielle), l'arrêté du 7 juillet 2023 en classe C (non lu). Le fait que l'application rende un paramètre configurable ne vaut pas approbation.
