-- ============================================================
-- TutorMatch — Schéma complet de la base de données
-- Compatible MySQL 5.7+ / MariaDB 10.3+ / phpMyAdmin
-- ============================================================
-- Mot de passe des comptes demo : password
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ── Suppression des tables existantes (ré-import sans erreur) ─
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS cancellations;
DROP TABLE IF EXISTS reschedule_requests;
DROP TABLE IF EXISTS appointment_status_log;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS availability;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS provider_profiles;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS admin_config;
DROP TABLE IF EXISTS users;

-- ── users ─────────────────────────────────────────────────────
CREATE TABLE users (
    id         INT UNSIGNED      AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120)      NOT NULL,
    email      VARCHAR(180)      NOT NULL UNIQUE,
    password   VARCHAR(255)      NOT NULL,
    role       ENUM('admin','provider','client','visitor') NOT NULL DEFAULT 'client',
    avatar     VARCHAR(255)      DEFAULT NULL,
    bio        TEXT              DEFAULT NULL,
    phone      VARCHAR(30)       DEFAULT NULL,
    location   VARCHAR(120)      DEFAULT NULL,
    is_active  TINYINT(1)        NOT NULL DEFAULT 1,
    created_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── categories ────────────────────────────────────────────────
CREATE TABLE categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL UNIQUE,
    slug        VARCHAR(110) NOT NULL UNIQUE,
    description TEXT         DEFAULT NULL,
    icon        VARCHAR(80)  DEFAULT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── admin_config ──────────────────────────────────────────────
CREATE TABLE admin_config (
    id         INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    cfg_key    VARCHAR(60)   NOT NULL UNIQUE,
    cfg_value  VARCHAR(255)  NOT NULL DEFAULT '',
    updated_at DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── provider_profiles ─────────────────────────────────────────
CREATE TABLE provider_profiles (
    id             INT UNSIGNED   AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED   NOT NULL UNIQUE,
    headline       VARCHAR(200)   DEFAULT NULL,
    education      VARCHAR(255)   DEFAULT NULL,
    experience_yrs TINYINT UNSIGNED DEFAULT 0,
    hourly_rate    DECIMAL(8,2)   DEFAULT NULL,
    languages      VARCHAR(200)   DEFAULT NULL,
    is_approved    TINYINT(1)     NOT NULL DEFAULT 0,
    rating_avg     DECIMAL(3,2)   DEFAULT 0.00,
    rating_count   INT UNSIGNED   DEFAULT 0,
    created_at     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_pp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── services ──────────────────────────────────────────────────
CREATE TABLE services (
    id           INT UNSIGNED   AUTO_INCREMENT PRIMARY KEY,
    provider_id  INT UNSIGNED   NOT NULL,
    category_id  INT UNSIGNED   NOT NULL,
    title        VARCHAR(200)   NOT NULL,
    description  TEXT           DEFAULT NULL,
    price        DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
    duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    mode         ENUM('online','in-person','both') NOT NULL DEFAULT 'both',
    is_active    TINYINT(1)     NOT NULL DEFAULT 1,
    created_at   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_svc_provider FOREIGN KEY (provider_id) REFERENCES users(id)       ON DELETE CASCADE,
    CONSTRAINT fk_svc_category FOREIGN KEY (category_id) REFERENCES categories(id)  ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── availability ──────────────────────────────────────────────
CREATE TABLE availability (
    id          INT UNSIGNED   AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED   NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL COMMENT '0=Dim 1=Lun 2=Mar 3=Mer 4=Jeu 5=Ven 6=Sam',
    start_time  TIME           NOT NULL,
    end_time    TIME           NOT NULL,
    is_active   TINYINT(1)     NOT NULL DEFAULT 1,
    created_at  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_avail_provider FOREIGN KEY (provider_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── appointments ──────────────────────────────────────────────
CREATE TABLE appointments (
    id              INT UNSIGNED   AUTO_INCREMENT PRIMARY KEY,
    service_id      INT UNSIGNED   NOT NULL,
    client_id       INT UNSIGNED   NOT NULL,
    provider_id     INT UNSIGNED   NOT NULL,
    scheduled_at    DATETIME       NOT NULL,
    duration_min    SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    mode            ENUM('online','in-person') NOT NULL DEFAULT 'online',
    status          ENUM('requested','confirmed','cancelled','completed','no_show') NOT NULL DEFAULT 'requested',
    notes           TEXT           DEFAULT NULL,
    price           DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
    override_by     INT UNSIGNED   DEFAULT NULL COMMENT 'ID admin ayant forcé le statut',
    override_reason TEXT           DEFAULT NULL,
    created_at      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_apt_service   FOREIGN KEY (service_id)  REFERENCES services(id) ON DELETE RESTRICT,
    CONSTRAINT fk_apt_client    FOREIGN KEY (client_id)   REFERENCES users(id)    ON DELETE CASCADE,
    CONSTRAINT fk_apt_provider  FOREIGN KEY (provider_id) REFERENCES users(id)    ON DELETE CASCADE,
    CONSTRAINT fk_apt_override  FOREIGN KEY (override_by) REFERENCES users(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── appointment_status_log ────────────────────────────────────
CREATE TABLE appointment_status_log (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT UNSIGNED NOT NULL,
    old_status     VARCHAR(30)  DEFAULT NULL,
    new_status     VARCHAR(30)  NOT NULL,
    changed_by     INT UNSIGNED DEFAULT NULL,
    note           TEXT         DEFAULT NULL,
    changed_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_apt  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_log_user FOREIGN KEY (changed_by)     REFERENCES users(id)        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── reschedule_requests ───────────────────────────────────────
CREATE TABLE reschedule_requests (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_id   INT UNSIGNED NOT NULL,
    requested_by     INT UNSIGNED NOT NULL,
    new_scheduled_at DATETIME     NOT NULL,
    reason           TEXT         DEFAULT NULL,
    status           ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rr_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_rr_user        FOREIGN KEY (requested_by)   REFERENCES users(id)        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── cancellations ─────────────────────────────────────────────
CREATE TABLE cancellations (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT UNSIGNED NOT NULL UNIQUE,
    cancelled_by   INT UNSIGNED NOT NULL,
    reason         TEXT         NOT NULL,
    cancelled_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cancel_apt  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_cancel_user FOREIGN KEY (cancelled_by)   REFERENCES users(id)        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── reviews ───────────────────────────────────────────────────
CREATE TABLE reviews (
    id             INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT UNSIGNED     NOT NULL UNIQUE,
    client_id      INT UNSIGNED     NOT NULL,
    provider_id    INT UNSIGNED     NOT NULL,
    rating         TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comment        TEXT             DEFAULT NULL,
    is_visible     TINYINT(1)       NOT NULL DEFAULT 1,
    created_at     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rev_apt      FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_client   FOREIGN KEY (client_id)      REFERENCES users(id)        ON DELETE CASCADE,
    CONSTRAINT fk_rev_provider FOREIGN KEY (provider_id)    REFERENCES users(id)        ON DELETE CASCADE,
    CONSTRAINT chk_rating      CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── messages ──────────────────────────────────────────────────
CREATE TABLE messages (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id   INT UNSIGNED NOT NULL,
    receiver_id INT UNSIGNED NOT NULL,
    subject     VARCHAR(200) DEFAULT NULL,
    body        TEXT         NOT NULL,
    is_read     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_msg_sender   FOREIGN KEY (sender_id)   REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_receiver FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── notifications ─────────────────────────────────────────────
CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(60)  NOT NULL,
    title      VARCHAR(200) NOT NULL,
    body       TEXT         DEFAULT NULL,
    link       VARCHAR(255) DEFAULT NULL,
    is_read    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- DONNÉES D'EXEMPLE
-- ============================================================

-- ── Configuration admin ───────────────────────────────────────
INSERT INTO admin_config (cfg_key, cfg_value) VALUES
('slot_length', '30'),
('buffer_time', '0'),
('time_format', 'H:i');

-- ── Catégories ────────────────────────────────────────────────
INSERT INTO categories (name, slug, description, icon) VALUES
('Mathématiques', 'mathematiques', 'Algèbre, Calcul, Statistiques et plus',     '➕'),
('Sciences',      'sciences',      'Physique, Chimie, Biologie',                '🔬'),
('Langues',       'langues',       'Anglais, Français, Espagnol, Arabe',        '🌍'),
('Informatique',  'informatique',  'Python, Java, Web, Algorithmique',          '💻'),
('Histoire-Géo',  'histoire-geo',  'Histoire mondiale, Géographie, Éducation civique', '📜'),
('Prépa Examens', 'prepa-examens', 'BAC, BTS, TOEFL, concours',                '📝');

-- ── Utilisateurs (mot de passe : password) ────────────────────
-- Hash bcrypt de "password" généré avec password_hash()
INSERT INTO users (name, email, password, role, location, bio) VALUES
('Admin',          'admin@tutoring.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',    'Paris',    'Administrateur système'),
('Marie Dubois',   'marie@tutoring.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'provider', 'Lyon',     'Tutrice en mathématiques passionnée, 8 ans d\'expérience lycée et université.'),
('Ahmed Hassan',   'ahmed@tutoring.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'provider', 'Paris',    'Ingénieur logiciel et tuteur en informatique, spécialiste Python, algorithmique et développement web.'),
('Sophie Laurent', 'sophie@tutoring.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'provider', 'Bordeaux', 'Professeure de français langue maternelle, coaching linguistique et littérature.'),
('Lucas Martin',   'lucas@tutoring.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'client',   'Lyon',     NULL),
('Emma Petit',     'emma@tutoring.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'client',   'Paris',    NULL);

-- ── Profils tuteurs ───────────────────────────────────────────
INSERT INTO provider_profiles (user_id, headline, education, experience_yrs, hourly_rate, languages, is_approved, rating_avg, rating_count) VALUES
(2, 'Experte en Maths — Lycée & Université', 'Master Mathématiques, ENS Lyon',              8, 35.00, 'Français, Anglais',         1, 4.80, 2),
(3, 'Dev Full-Stack & Tuteur Informatique',  'Licence Informatique, Paris-Saclay',           5, 40.00, 'Anglais, Arabe, Français',  1, 4.90, 1),
(4, 'Coach Français Langue & Littérature',   'Master Lettres Françaises, Bordeaux III',      6, 30.00, 'Français, Anglais',         1, 4.70, 1);

-- ── Services ──────────────────────────────────────────────────
INSERT INTO services (provider_id, category_id, title, description, price, duration_min, mode) VALUES
(2, 1, 'Algèbre & Calcul Différentiel',     'Des polynômes au calcul différentiel. Idéal pour la prépa BAC.',    35.00,  60, 'both'),
(2, 1, 'Statistiques pour l\'Université',   'Stats descriptives et inférentielles, tests d\'hypothèses.',         35.00,  90, 'online'),
(2, 6, 'Intensif Maths BAC',                'Sessions de préparation à l\'examen avec annales corrigées.',        40.00,  90, 'both'),
(3, 4, 'Python — Débutant',                 'Apprendre Python de zéro : variables, boucles, fonctions, POO.',     40.00,  60, 'online'),
(3, 4, 'Algorithmes & Structures de données','Tableaux, listes chaînées, arbres, tri, complexité Big-O.',         40.00,  90, 'online'),
(3, 4, 'Développement Web : HTML/CSS/PHP',  'Créer de vrais sites web de A à Z.',                                 45.00, 120, 'online'),
(4, 3, 'Conversation & Grammaire Française','Améliorer la fluidité, la prononciation et l\'expression écrite.',   30.00,  60, 'both'),
(4, 6, 'Préparation TOEFL / Anglais',       'Compréhension, expression orale et écrite — prépa TOEFL complète.',  35.00,  90, 'online');

-- ── Disponibilités (Marie — user 2) ──────────────────────────
INSERT INTO availability (provider_id, day_of_week, start_time, end_time) VALUES
(2, 1, '09:00', '12:00'),
(2, 1, '14:00', '18:00'),
(2, 3, '09:00', '12:00'),
(2, 3, '14:00', '17:00'),
(2, 5, '10:00', '14:00');

-- ── Disponibilités (Ahmed — user 3) ──────────────────────────
INSERT INTO availability (provider_id, day_of_week, start_time, end_time) VALUES
(3, 2, '18:00', '21:00'),
(3, 4, '18:00', '21:00'),
(3, 6, '10:00', '16:00');

-- ── Disponibilités (Sophie — user 4) ─────────────────────────
INSERT INTO availability (provider_id, day_of_week, start_time, end_time) VALUES
(4, 1, '14:00', '19:00'),
(4, 3, '14:00', '19:00'),
(4, 5, '09:00', '13:00');

-- ── Rendez-vous exemples ──────────────────────────────────────
INSERT INTO appointments (service_id, client_id, provider_id, scheduled_at, duration_min, mode, status, notes, price) VALUES
(1, 5, 2, DATE_ADD(NOW(), INTERVAL  3 DAY),  60, 'online',    'requested', 'J\'ai besoin d\'aide sur les dérivées', 35.00),
(4, 5, 3, DATE_ADD(NOW(), INTERVAL  5 DAY),  60, 'online',    'confirmed', 'Débutant complet',                      40.00),
(7, 6, 4, DATE_SUB(NOW(), INTERVAL  7 DAY),  60, 'in-person', 'completed', NULL,                                    30.00),
(1, 6, 2, DATE_SUB(NOW(), INTERVAL 14 DAY),  60, 'online',    'completed', NULL,                                    35.00);

-- ── Logs de statut ────────────────────────────────────────────
INSERT INTO appointment_status_log (appointment_id, old_status, new_status, changed_by, note) VALUES
(1, NULL,        'requested', 5, 'Réservation initiale'),
(2, NULL,        'requested', 5, 'Réservation initiale'),
(2, 'requested', 'confirmed', 3, 'Confirmé par le tuteur'),
(3, NULL,        'requested', 6, 'Réservation initiale'),
(3, 'requested', 'confirmed', 4, 'Confirmé par le tuteur'),
(3, 'confirmed', 'completed', 4, 'Session terminée'),
(4, NULL,        'requested', 6, 'Réservation initiale'),
(4, 'requested', 'confirmed', 2, 'Confirmé par le tuteur'),
(4, 'confirmed', 'completed', 2, 'Session terminée');

-- ── Avis ──────────────────────────────────────────────────────
INSERT INTO reviews (appointment_id, client_id, provider_id, rating, comment) VALUES
(3, 6, 4, 5, 'Sophie est une enseignante incroyable. Très patiente et explications très claires. Je recommande vivement !'),
(4, 6, 2, 5, 'Marie a enfin fait que le calcul différentiel soit logique pour moi. Je re-réserverai sans hésiter.');

-- ── Mise à jour des moyennes de notes ────────────────────────
UPDATE provider_profiles SET rating_avg = 4.70, rating_count = 1 WHERE user_id = 4;
UPDATE provider_profiles SET rating_avg = 4.80, rating_count = 1 WHERE user_id = 2;

-- ── Notifications exemples ────────────────────────────────────
INSERT INTO notifications (user_id, type, title, body, link) VALUES
(5, 'booking_confirmed', 'Session confirmée !',    'Votre session Python avec Ahmed a été confirmée.',     '/pages/my_bookings.php'),
(3, 'new_booking',       'Nouvelle demande',        'Lucas Martin a demandé une session Python.',           '/pages/provider_dashboard.php'),
(6, 'review_prompt',     'Laissez un avis',         'Comment s\'est passée votre session avec Sophie ?',   '/pages/review.php?apt_id=3');

-- ── Message exemple ───────────────────────────────────────────
INSERT INTO messages (sender_id, receiver_id, subject, body) VALUES
(5, 3, 'Question sur la session Python', 'Bonjour Ahmed, je suis un débutant complet. Est-ce que la session couvrira aussi l\'installation de Python ?');

-- ============================================================
-- FIN DU SCHÉMA
-- ============================================================
