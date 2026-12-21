/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.19-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: tech_data
-- ------------------------------------------------------
-- Server version	10.11.19-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `admin_audit_logs`
--

DROP TABLE IF EXISTS `admin_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_audit_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `log_file` varchar(80) NOT NULL,
  `occurred_at` datetime NOT NULL,
  `account` varchar(60) NOT NULL DEFAULT 'guest',
  `action` varchar(60) NOT NULL,
  `page` varchar(190) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  `location` varchar(160) NOT NULL DEFAULT '',
  `device` varchar(180) NOT NULL DEFAULT '',
  `user_agent` varchar(400) NOT NULL DEFAULT '',
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_occurred` (`occurred_at`),
  KEY `idx_audit_account` (`account`),
  KEY `idx_audit_file` (`log_file`)
) ENGINE=InnoDB AUTO_INCREMENT=135 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_audit_logs`
--

LOCK TABLES `admin_audit_logs` WRITE;
/*!40000 ALTER TABLE `admin_audit_logs` DISABLE KEYS */;
INSERT INTO `admin_audit_logs` VALUES
(32,'admin-audit-2026-11-13.log','2026-11-13 21:45:29','guest','admin_denied','/blogs-fix-attach/admin/','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened an admin URL without a session\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 22:45:29'),
(33,'admin-audit-2026-11-13.log','2026-11-13 21:45:29','guest','login_page_open','/blogs-fix-attach/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 22:45:29'),
(34,'admin-audit-2026-11-13.log','2026-11-13 21:45:51','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 22:45:51'),
(35,'admin-audit-2026-11-13.log','2026-11-13 21:45:54','admin','login_fail','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Failed admin login\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"admin\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-13 22:45:54'),
(36,'admin-audit-2026-11-13.log','2026-11-13 21:46:19','guest','admin_denied','/blogs-developing/admin/','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened an admin URL without a session\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 22:46:19'),
(37,'admin-audit-2026-11-13.log','2026-11-13 21:46:19','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 22:46:19'),
(38,'admin-audit-2026-11-13.log','2026-11-13 21:46:23','admin','login_fail','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Failed admin login\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"admin\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-13 22:46:23'),
(39,'admin-audit-2026-11-13.log','2026-11-13 22:06:43','admin','login_fail','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Failed admin login\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"admin\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-13 23:06:43'),
(40,'admin-audit-2026-11-13.log','2026-11-13 22:06:59','ahmed.mo.abubakr@gmail.com','password_reset_unknown','/blogs-developing/admin/forgot','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Reset requested for an unknown, inactive or email-less account\",\"method\":\"POST\",\"script\":\"forgot.php\",\"query\":[],\"post\":{\"csrf\":\"[redacted]\",\"identity\":\"ahmed.mo.abubakr@gmail.com\"},\"files\":[]}','2026-11-13 23:06:59'),
(41,'admin-audit-2026-11-13.log','2026-11-13 22:07:54','guest','login_page_open','/blogs-developing/admin/login','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:07:54'),
(42,'admin-audit-2026-11-13.log','2026-11-13 22:08:08','admin','password_reset_sent','/blogs-developing/admin/forgot','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin password reset email requested\",\"method\":\"POST\",\"script\":\"forgot.php\",\"query\":[],\"post\":{\"csrf\":\"[redacted]\",\"identity\":\"ahmed.mo.abubakr@gmail.com\"},\"files\":[]}','2026-11-13 23:08:08'),
(43,'admin-audit-2026-11-13.log','2026-11-13 22:08:10','admin','password_reset_sent','/blogs-developing/admin/forgot','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin password reset email requested\",\"method\":\"POST\",\"script\":\"forgot.php\",\"query\":[],\"post\":{\"csrf\":\"[redacted]\",\"identity\":\"ahmed.mo.abubakr@gmail.com\"},\"files\":[]}','2026-11-13 23:08:10'),
(44,'admin-audit-2026-11-13.log','2026-11-13 22:08:51','admin','password_reset_done','/blogs-developing/admin/reset','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin password reset through the emailed link\",\"method\":\"POST\",\"script\":\"reset.php\",\"query\":{\"token\":\"[redacted]\"},\"post\":{\"token\":\"[redacted]\",\"csrf\":\"[redacted]\",\"password\":\"[redacted]\",\"password_confirm\":\"[redacted]\"},\"files\":[]}','2026-11-13 23:08:51'),
(45,'admin-audit-2026-11-13.log','2026-11-13 22:08:51','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:08:51'),
(46,'admin-audit-2026-11-13.log','2026-11-13 22:09:01','admin','login_success','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed in\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"admin\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-13 23:09:01'),
(47,'admin-audit-2026-11-13.log','2026-11-13 22:09:01','admin','page_open','/blogs-developing/admin/dashboard.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:01'),
(48,'admin-audit-2026-11-13.log','2026-11-13 22:09:06','admin','page_open','/blogs-developing/admin/article_submissions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_submissions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:06'),
(49,'admin-audit-2026-11-13.log','2026-11-13 22:09:09','admin','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:09'),
(50,'admin-audit-2026-11-13.log','2026-11-13 22:09:14','admin','page_open','/blogs-developing/admin/category_edit.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"category_edit.php\",\"query\":{\"id\":\"1\"},\"post\":[],\"files\":[]}','2026-11-13 23:09:14'),
(51,'admin-audit-2026-11-13.log','2026-11-13 22:09:34','admin','page_open','/blogs-developing/admin/category_suggestions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"category_suggestions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:34'),
(52,'admin-audit-2026-11-13.log','2026-11-13 22:09:40','admin','page_open','/blogs-developing/admin/article_taxonomy','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_taxonomy.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:40'),
(53,'admin-audit-2026-11-13.log','2026-11-13 22:09:46','admin','page_open','/blogs-developing/admin/settings','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"settings.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:46'),
(54,'admin-audit-2026-11-13.log','2026-11-13 22:09:58','admin','page_open','/blogs-developing/admin/users','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"users.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:09:58'),
(55,'admin-audit-2026-11-13.log','2026-11-13 22:10:04','admin','page_open','/blogs-developing/admin/user_permissions.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"user_permissions.php\",\"query\":{\"id\":\"4\"},\"post\":[],\"files\":[]}','2026-11-13 23:10:04'),
(56,'admin-audit-2026-11-13.log','2026-11-13 22:10:34','admin','page_open','/blogs-developing/admin/roles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"roles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:10:34'),
(57,'admin-audit-2026-11-13.log','2026-11-13 22:11:09','admin','page_open','/blogs-developing/admin/role_edit.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"role_edit.php\",\"query\":{\"id\":\"8\"},\"post\":[],\"files\":[]}','2026-11-13 23:11:09'),
(58,'admin-audit-2026-11-13.log','2026-11-13 22:11:17','admin','page_open','/blogs-developing/admin/roles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"roles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-13 23:11:17'),
(59,'admin-audit-2026-11-14.log','2026-11-14 15:39:15','admin','page_open','/blogs-developing/admin/','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:15'),
(60,'admin-audit-2026-11-14.log','2026-11-14 15:39:19','admin','logout','/blogs-developing/admin/logout','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed out\",\"method\":\"GET\",\"script\":\"logout.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:19'),
(61,'admin-audit-2026-11-14.log','2026-11-14 15:39:19','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:19'),
(62,'admin-audit-2026-11-14.log','2026-11-14 15:39:41','demo.editor','login_success','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed in\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"demo.editor\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-14 16:39:41'),
(63,'admin-audit-2026-11-14.log','2026-11-14 15:39:41','demo.editor','page_open','/blogs-developing/admin/dashboard.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:41'),
(64,'admin-audit-2026-11-14.log','2026-11-14 15:39:44','demo.editor','page_open','/blogs-developing/admin/articles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"articles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:44'),
(65,'admin-audit-2026-11-14.log','2026-11-14 15:39:46','demo.editor','page_open','/blogs-developing/admin/article_submissions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_submissions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:46'),
(66,'admin-audit-2026-11-14.log','2026-11-14 15:39:47','demo.editor','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:47'),
(67,'admin-audit-2026-11-14.log','2026-11-14 15:39:49','demo.editor','page_open','/blogs-developing/admin/tags','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tags.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:49'),
(68,'admin-audit-2026-11-14.log','2026-11-14 15:39:50','demo.editor','page_open','/blogs-developing/admin/article_submissions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_submissions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:39:50'),
(69,'admin-audit-2026-11-14.log','2026-11-14 15:40:01','demo.editor','page_open','/blogs-developing/admin/tags','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tags.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:01'),
(70,'admin-audit-2026-11-14.log','2026-11-14 15:40:07','demo.editor','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:07'),
(71,'admin-audit-2026-11-14.log','2026-11-14 15:40:11','demo.editor','page_open','/blogs-developing/admin/category_suggestions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"category_suggestions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:11'),
(72,'admin-audit-2026-11-14.log','2026-11-14 15:40:12','demo.editor','logout','/blogs-developing/admin/logout','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed out\",\"method\":\"GET\",\"script\":\"logout.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:12'),
(73,'admin-audit-2026-11-14.log','2026-11-14 15:40:12','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:12'),
(74,'admin-audit-2026-11-14.log','2026-11-14 15:40:30','demo.reviewer','login_success','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed in\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"demo.reviewer\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-14 16:40:30'),
(75,'admin-audit-2026-11-14.log','2026-11-14 15:40:30','demo.reviewer','page_open','/blogs-developing/admin/dashboard.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:30'),
(76,'admin-audit-2026-11-14.log','2026-11-14 15:40:33','demo.reviewer','page_open','/blogs-developing/admin/article_submissions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_submissions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:33'),
(77,'admin-audit-2026-11-14.log','2026-11-14 15:40:39','demo.reviewer','page_open','/blogs-developing/admin/articles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"articles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:39'),
(78,'admin-audit-2026-11-14.log','2026-11-14 15:40:40','demo.reviewer','page_open','/blogs-developing/admin/tags','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tags.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:40'),
(79,'admin-audit-2026-11-14.log','2026-11-14 15:40:43','demo.reviewer','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:43'),
(80,'admin-audit-2026-11-14.log','2026-11-14 15:40:44','demo.reviewer','page_open','/blogs-developing/admin/category_suggestions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"category_suggestions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:44'),
(81,'admin-audit-2026-11-14.log','2026-11-14 15:40:46','demo.reviewer','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 16:40:46'),
(82,'admin-audit-2026-11-14.log','2026-11-14 16:17:52','demo.reviewer','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:17:52'),
(83,'admin-audit-2026-11-14.log','2026-11-14 16:19:20','guest','login_fail','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Failed admin login\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:20'),
(84,'admin-audit-2026-11-14.log','2026-11-14 16:19:25','admin','login_success','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed in\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"admin\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-14 17:19:25'),
(85,'admin-audit-2026-11-14.log','2026-11-14 16:19:25','admin','page_open','/blogs-developing/admin/dashboard.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:25'),
(86,'admin-audit-2026-11-14.log','2026-11-14 16:19:30','admin','page_open','/blogs-developing/admin/articles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"articles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:30'),
(87,'admin-audit-2026-11-14.log','2026-11-14 16:19:36','admin','page_open','/blogs-developing/admin/articles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"articles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:36'),
(88,'admin-audit-2026-11-14.log','2026-11-14 16:19:43','admin','page_open','/blogs-developing/admin/admins','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"admins.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:43'),
(89,'admin-audit-2026-11-14.log','2026-11-14 16:19:45','admin','page_open','/blogs-developing/admin/standard_terms','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"standard_terms.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:45'),
(90,'admin-audit-2026-11-14.log','2026-11-14 16:19:46','admin','page_open','/blogs-developing/admin/tools','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tools.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:46'),
(91,'admin-audit-2026-11-14.log','2026-11-14 16:19:48','admin','page_open','/blogs-developing/admin/events','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"events.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:48'),
(92,'admin-audit-2026-11-14.log','2026-11-14 16:19:49','admin','page_open','/blogs-developing/admin/topics','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"topics.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:49'),
(93,'admin-audit-2026-11-14.log','2026-11-14 16:19:52','admin','page_open','/blogs-developing/admin/article_submissions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_submissions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:52'),
(94,'admin-audit-2026-11-14.log','2026-11-14 16:19:53','admin','page_open','/blogs-developing/admin/tags','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tags.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:53'),
(95,'admin-audit-2026-11-14.log','2026-11-14 16:19:54','admin','page_open','/blogs-developing/admin/category_suggestions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"category_suggestions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:19:54'),
(96,'admin-audit-2026-11-14.log','2026-11-14 16:20:12','admin','page_open','/blogs-developing/admin/settings','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"settings.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:20:12'),
(97,'admin-audit-2026-11-14.log','2026-11-14 16:20:36','admin','page_open','/blogs-developing/admin/users','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"users.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 17:20:36'),
(98,'admin-audit-2026-11-14.log','2026-11-14 17:19:10','admin','page_open','/blogs-developing/admin/users','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"users.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 18:19:10'),
(99,'admin-audit-2026-11-14.log','2026-11-14 17:19:15','admin','page_open','/blogs-developing/admin/roles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"roles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 18:19:15'),
(100,'admin-audit-2026-11-14.log','2026-11-14 17:25:55','demo.reviewer','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 18:25:55'),
(101,'admin-audit-2026-11-14.log','2026-11-14 17:25:57','demo.reviewer','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-14 18:25:57'),
(102,'admin-audit-2026-11-15.log','2026-11-15 09:57:14','admin','page_open','/blogs-developing/admin/dashboard.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 10:57:14'),
(103,'admin-audit-2026-11-15.log','2026-11-15 09:57:17','admin','logout','/blogs-developing/admin/logout','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed out\",\"method\":\"GET\",\"script\":\"logout.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 10:57:17'),
(104,'admin-audit-2026-11-15.log','2026-11-15 09:57:17','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 10:57:17'),
(105,'admin-audit-2026-11-15.log','2026-11-15 16:41:43','guest','login_page_open','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened the admin login page\",\"method\":\"GET\",\"script\":\"login.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:41:43'),
(106,'admin-audit-2026-11-15.log','2026-11-15 16:41:51','admin','login_success','/blogs-developing/admin/login.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Admin signed in\",\"method\":\"POST\",\"script\":\"login.php\",\"query\":[],\"post\":{\"username\":\"admin\",\"password\":\"[redacted]\"},\"files\":[]}','2026-11-15 17:41:51'),
(107,'admin-audit-2026-11-15.log','2026-11-15 16:41:51','admin','page_open','/blogs-developing/admin/dashboard.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"dashboard.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:41:51'),
(108,'admin-audit-2026-11-15.log','2026-11-15 16:41:57','admin','page_open','/blogs-developing/admin/articles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"articles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:41:57'),
(109,'admin-audit-2026-11-15.log','2026-11-15 16:42:08','admin','page_open','/blogs-developing/admin/article/2','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_edit.php\",\"query\":{\"id\":\"2\"},\"post\":[],\"files\":[]}','2026-11-15 17:42:08'),
(110,'admin-audit-2026-11-15.log','2026-11-15 16:42:36','admin','page_open','/blogs-developing/admin/standards','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"standards.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:36'),
(111,'admin-audit-2026-11-15.log','2026-11-15 16:42:38','admin','page_open','/blogs-developing/admin/standard_terms','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"standard_terms.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:38'),
(112,'admin-audit-2026-11-15.log','2026-11-15 16:42:39','admin','page_open','/blogs-developing/admin/tools','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tools.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:39'),
(113,'admin-audit-2026-11-15.log','2026-11-15 16:42:41','admin','page_open','/blogs-developing/admin/events','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"events.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:41'),
(114,'admin-audit-2026-11-15.log','2026-11-15 16:42:44','admin','page_open','/blogs-developing/admin/article_submissions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"article_submissions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:44'),
(115,'admin-audit-2026-11-15.log','2026-11-15 16:42:54','admin','page_open','/blogs-developing/admin/tags','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"tags.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:54'),
(116,'admin-audit-2026-11-15.log','2026-11-15 16:42:58','admin','page_open','/blogs-developing/admin/categories','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"categories.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:42:58'),
(117,'admin-audit-2026-11-15.log','2026-11-15 16:43:02','admin','page_open','/blogs-developing/admin/category_suggestions','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"category_suggestions.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:43:02'),
(118,'admin-audit-2026-11-15.log','2026-11-15 16:43:09','admin','page_open','/blogs-developing/admin/users','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"users.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:43:09'),
(119,'admin-audit-2026-11-15.log','2026-11-15 16:43:12','admin','page_open','/blogs-developing/admin/user_permissions.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"user_permissions.php\",\"query\":{\"id\":\"2\"},\"post\":[],\"files\":[]}','2026-11-15 17:43:12'),
(120,'admin-audit-2026-11-15.log','2026-11-15 16:43:20','admin','page_open','/blogs-developing/admin/roles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"roles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:43:20'),
(121,'admin-audit-2026-11-15.log','2026-11-15 16:43:26','admin','page_open','/blogs-developing/admin/users','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"users.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:43:26'),
(122,'admin-audit-2026-11-15.log','2026-11-15 16:43:39','admin','page_open','/blogs-developing/admin/roles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"roles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:43:39'),
(123,'admin-audit-2026-11-15.log','2026-11-15 16:43:46','admin','page_open','/blogs-developing/admin/role_edit.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"role_edit.php\",\"query\":{\"id\":\"2\"},\"post\":[],\"files\":[]}','2026-11-15 17:43:46'),
(124,'admin-audit-2026-11-15.log','2026-11-15 16:44:34','admin','page_open','/blogs-developing/admin/roles','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"roles.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:44:34'),
(125,'admin-audit-2026-11-15.log','2026-11-15 16:44:37','admin','page_open','/blogs-developing/admin/users','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"users.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:44:37'),
(126,'admin-audit-2026-11-15.log','2026-11-15 16:44:39','admin','page_open','/blogs-developing/admin/user_permissions.php','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"user_permissions.php\",\"query\":{\"id\":\"2\"},\"post\":[],\"files\":[]}','2026-11-15 17:44:39'),
(127,'admin-audit-2026-11-15.log','2026-11-15 16:45:02','admin','page_open','/blogs-developing/admin/admins','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"admins.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:45:02'),
(128,'admin-audit-2026-11-15.log','2026-11-15 16:45:07','admin','page_open','/blogs-developing/admin/contacts','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"contacts.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:45:07'),
(129,'admin-audit-2026-11-15.log','2026-11-15 16:45:43','admin','page_open','/blogs-developing/admin/contacts','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"contacts.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:45:43'),
(130,'admin-audit-2026-11-15.log','2026-11-15 16:45:46','admin','page_open','/blogs-developing/admin/contacts','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"contacts.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:45:46'),
(131,'admin-audit-2026-11-15.log','2026-11-15 16:45:48','admin','page_open','/blogs-developing/admin/contacts','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"contacts.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:45:48'),
(132,'admin-audit-2026-11-15.log','2026-11-15 16:45:51','admin','page_open','/blogs-developing/admin/contacts','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"contacts.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:45:51'),
(133,'admin-audit-2026-11-15.log','2026-11-15 16:48:05','admin','page_open','/blogs-developing/admin/contacts','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"contacts.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:48:05'),
(134,'admin-audit-2026-11-15.log','2026-11-15 16:48:45','admin','page_open','/blogs-developing/admin/settings','::1','Localhost','Chrome on Windows (desktop)','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36','{\"summary\":\"Opened admin page\",\"method\":\"GET\",\"script\":\"settings.php\",\"query\":[],\"post\":[],\"files\":[]}','2026-11-15 17:48:45');
/*!40000 ALTER TABLE `admin_audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admin_users`
--

DROP TABLE IF EXISTS `admin_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `name` varchar(120) NOT NULL DEFAULT '',
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `company` varchar(160) DEFAULT NULL,
  `title` varchar(120) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `email_verified_at` datetime DEFAULT NULL,
  `invite_token_hash` varchar(64) DEFAULT NULL,
  `invite_expires_at` datetime DEFAULT NULL,
  `reset_token_hash` varchar(64) DEFAULT NULL,
  `reset_expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `uniq_admin_email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_users`
--

LOCK TABLES `admin_users` WRITE;
/*!40000 ALTER TABLE `admin_users` DISABLE KEYS */;
INSERT INTO `admin_users` VALUES
(1,'admin','$2y$12$hrIIEJzPPRK0AV82cdEdyuqZd4WFUJdm/8t60xzdZUUksSPTR2Dye','','ahmed.mo.abubakr@gmail.com',NULL,NULL,NULL,1,'2026-11-10 12:37:28',NULL,NULL,NULL,NULL,'2026-11-10 12:37:28','2026-11-13 23:08:51'),
(2,'demo.editor','$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue','Omar Nabil','demo.editor@demo.invalid',NULL,NULL,NULL,1,'2026-11-14 16:31:58',NULL,NULL,NULL,NULL,'2026-11-14 16:31:58','2026-11-14 16:31:58'),
(3,'demo.reviewer','$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue','Dr. Mona Adel','demo.reviewer@demo.invalid',NULL,NULL,NULL,1,'2026-11-14 16:31:58',NULL,NULL,NULL,NULL,'2026-11-14 16:31:58','2026-11-14 16:31:58'),
(4,'demo.super','$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue','Bakr','demo.super@demo.invalid',NULL,NULL,NULL,1,'2026-11-14 16:31:58',NULL,NULL,NULL,NULL,'2026-11-14 16:31:58','2026-11-14 16:31:58');
/*!40000 ALTER TABLE `admin_users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `api_keys`
--

DROP TABLE IF EXISTS `api_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_keys` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `key_prefix` char(8) NOT NULL COMMENT 'first characters of the key, shown in the dashboard to identify it',
  `key_hash` char(64) NOT NULL COMMENT 'sha256 of the full key',
  `owner_user_id` int(10) unsigned NOT NULL COMMENT 'the service account this key acts as',
  `scopes` text NOT NULL COMMENT 'JSON list of permission slugs the key may use; empty list = no access',
  `expires_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `last_used_ip` varchar(45) DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_by` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_keys_hash` (`key_hash`),
  UNIQUE KEY `uq_api_keys_prefix` (`key_prefix`),
  KEY `idx_api_keys_owner` (`owner_user_id`),
  KEY `fk_ak_revoked` (`revoked_by`),
  KEY `fk_ak_created` (`created_by`),
  CONSTRAINT `fk_ak_created` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ak_owner` FOREIGN KEY (`owner_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ak_revoked` FOREIGN KEY (`revoked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `api_keys`
--

LOCK TABLES `api_keys` WRITE;
/*!40000 ALTER TABLE `api_keys` DISABLE KEYS */;
/*!40000 ALTER TABLE `api_keys` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_categories`
--

DROP TABLE IF EXISTS `article_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_categories` (
  `article_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`article_id`,`category_id`),
  KEY `idx_ac_category` (`category_id`),
  KEY `fk_ac_user` (`assigned_by`),
  CONSTRAINT `fk_ac_article` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ac_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_ac_user` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_categories`
--

LOCK TABLES `article_categories` WRITE;
/*!40000 ALTER TABLE `article_categories` DISABLE KEYS */;
INSERT INTO `article_categories` VALUES
(2,1,1,NULL,'2026-11-10 12:37:47'),
(2,5,0,NULL,'2026-11-10 12:37:47'),
(3,2,0,NULL,'2026-11-10 12:37:47'),
(3,4,1,NULL,'2026-11-10 12:37:47'),
(4,3,1,NULL,'2026-11-10 12:37:47'),
(5,2,1,NULL,'2026-11-10 12:37:47'),
(5,5,0,NULL,'2026-11-10 12:37:47'),
(6,4,1,NULL,'2026-11-10 12:37:47');
/*!40000 ALTER TABLE `article_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_comments`
--

DROP TABLE IF EXISTS `article_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_comments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `article_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_article_comments` (`article_id`,`created_at`),
  KEY `fk_comment_user` (`user_id`),
  CONSTRAINT `fk_comment_article` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_comment_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_comments`
--

LOCK TABLES `article_comments` WRITE;
/*!40000 ALTER TABLE `article_comments` DISABLE KEYS */;
INSERT INTO `article_comments` VALUES
(1,6,9,'test','2026-11-15 17:47:38');
/*!40000 ALTER TABLE `article_comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_links`
--

DROP TABLE IF EXISTS `article_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_links` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `article_id` int(10) unsigned NOT NULL,
  `related_article_id` int(10) unsigned NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_article_pair` (`article_id`,`related_article_id`),
  KEY `idx_related` (`related_article_id`),
  CONSTRAINT `fk_link_a` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_link_b` FOREIGN KEY (`related_article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_links`
--

LOCK TABLES `article_links` WRITE;
/*!40000 ALTER TABLE `article_links` DISABLE KEYS */;
/*!40000 ALTER TABLE `article_links` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_ranges`
--

DROP TABLE IF EXISTS `article_ranges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_ranges` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `article_id` int(10) unsigned NOT NULL,
  `stage_label` varchar(80) NOT NULL,
  `environment_label` varchar(80) NOT NULL,
  `range_text` varchar(120) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `article_id` (`article_id`),
  CONSTRAINT `article_ranges_ibfk_1` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_ranges`
--

LOCK TABLES `article_ranges` WRITE;
/*!40000 ALTER TABLE `article_ranges` DISABLE KEYS */;
INSERT INTO `article_ranges` VALUES
(1,1,'Low Output','Decorative, ambient, orientation lighting','100–400 lm',NULL,1),
(2,1,'Medium Output','General task, residential, office lighting','400–1,500 lm',NULL,2),
(3,1,'High Output','High-ceiling commercial, industrial, floodlighting','> 1,500 lm',NULL,3);
/*!40000 ALTER TABLE `article_ranges` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_reviews`
--

DROP TABLE IF EXISTS `article_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_reviews` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `article_id` int(10) unsigned NOT NULL,
  `revision_id` int(10) unsigned NOT NULL,
  `reviewer_id` int(10) unsigned DEFAULT NULL,
  `decision` enum('approved','changes_requested','rejected') NOT NULL,
  `note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reviews_article` (`article_id`,`created_at`),
  KEY `idx_reviews_reviewer` (`reviewer_id`),
  KEY `fk_review_revision` (`revision_id`),
  CONSTRAINT `fk_review_article` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_review_revision` FOREIGN KEY (`revision_id`) REFERENCES `article_revisions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_review_user` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_reviews`
--

LOCK TABLES `article_reviews` WRITE;
/*!40000 ALTER TABLE `article_reviews` DISABLE KEYS */;
INSERT INTO `article_reviews` VALUES
(1,8,7,3,'changes_requested','Please add a source for the UGR 22 limit, then resubmit.','2026-11-10 12:37:47');
/*!40000 ALTER TABLE `article_reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_revisions`
--

DROP TABLE IF EXISTS `article_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_revisions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `article_id` int(10) unsigned NOT NULL,
  `revision_no` int(10) unsigned NOT NULL,
  `author_user_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `excerpt` varchar(300) NOT NULL,
  `markdown` mediumtext NOT NULL,
  `tag_names` text DEFAULT NULL COMMENT 'JSON list of tag names proposed by the author',
  `is_initial` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = first version of a brand-new article',
  `status` enum('pending','changes_requested','approved','rejected','withdrawn','superseded') NOT NULL DEFAULT 'pending',
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `decided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rev_article_no` (`article_id`,`revision_no`),
  KEY `idx_rev_status` (`status`,`submitted_at`),
  KEY `fk_rev_author` (`author_user_id`),
  CONSTRAINT `fk_rev_article` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rev_author` FOREIGN KEY (`author_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_revisions`
--

LOCK TABLES `article_revisions` WRITE;
/*!40000 ALTER TABLE `article_revisions` DISABLE KEYS */;
INSERT INTO `article_revisions` VALUES
(1,2,1,5,'Colour rendering index: what CRI really tells you','CRI compresses how eight pastel samples shift under a source into one number. Useful, but blind to saturated reds.','CRI (Ra) is the average shift of eight pastel test colours. Two lamps with the same CRI can still render red skin tones very differently, so read R9 and the spectrum too. Pair it with the colour temperature (CCT) of the source.','CRI,CCT',1,'approved','2026-11-08 12:37:47','2026-11-08 12:37:47'),
(2,3,1,3,'Reading UGR tables without getting lost','Unified glare rating predicts discomfort glare in a room. Learn which table row maps to your layout.','The unified glare rating (UGR) depends on room size, reflectances and luminaire layout. Pick the table row that matches your room index, then compare the value against the limit in EN 12464-1 for the task.','UGR,EN 12464-1,Glare',1,'approved','2026-11-08 12:37:47','2026-11-08 12:37:47'),
(3,4,1,4,'Flicker and headaches: the 100 Hz question','Why a driver that looks steady to the eye can still strain a worker over an eight hour shift.','Flicker at 100 Hz is invisible but measurable. Ripple in the driver current modulates light output; stroboscopic effects and headaches are reported at low frequencies and deep modulation.','Flicker',1,'approved','2026-11-08 12:37:47','2026-11-08 12:37:47'),
(4,5,1,5,'Choosing CCT for offices and clinics','4000 K is not always the answer. A practical table by room type.','Colour temperature (CCT) sets the mood of a room. Offices often use 3500 to 4000 K, clinics need good colour rendering, and circadian goals can justify cooler light in the morning.','CCT,Circadian',1,'approved','2026-11-08 12:37:47','2026-11-08 12:37:47'),
(5,6,1,3,'EN 12464-1 in plain language','Maintained illuminance, uniformity and glare limits, translated into design decisions.','EN 12464-1 sets maintained illuminance, uniformity, glare (UGR) and colour rendering requirements for indoor workplaces. This guide reads it task by task.','EN 12464-1',1,'approved','2026-11-08 12:37:47','2026-11-08 12:37:47'),
(6,7,1,7,'Daylight factor basics','How much of the sky reaches the work plane, and how to estimate it early in design.','The daylight factor compares indoor illuminance at the work plane with the outdoor value under an overcast sky. Window size, glazing and room depth drive it.','Daylight',1,'pending','2026-11-08 12:37:47',NULL),
(7,8,1,5,'Glare at night shifts','Why glare feels worse after midnight and what to do about it.','Night workers are more sensitive to glare. Check the UGR limit and add shielding; see the reviewer note about the 22 limit.','UGR,Glare',1,'changes_requested','2026-11-08 12:37:47',NULL),
(8,9,1,8,'Circadian lighting myths','Separating melatonin research from marketing claims.','Circadian lighting is often oversold. We look at what melatonin suppression research supports for offices.','Circadian',1,'pending','2026-11-08 12:37:47',NULL),
(16,2,2,5,'Colour rendering index: what CRI really tells you','CRI compresses how eight pastel samples shift under a source into one number. Useful, but blind to saturated reds.','CRI (Ra) is the average shift of eight pastel test colours. Two lamps with the same CRI can still render red skin tones very differently, so read R9 and the spectrum too. Pair it with the colour temperature (CCT) of the source. (typo fixed: saturated)','CRI,CCT',0,'pending','2026-11-09 12:37:47',NULL);
/*!40000 ALTER TABLE `article_revisions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_submissions`
--

DROP TABLE IF EXISTS `article_submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_submissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(160) NOT NULL,
  `topic` varchar(40) NOT NULL DEFAULT 'Community',
  `excerpt` varchar(300) NOT NULL,
  `markdown` mediumtext NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reject_reason` varchar(300) DEFAULT NULL,
  `decided_by` varchar(120) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `article_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sub_status` (`status`),
  KEY `idx_sub_user` (`user_id`),
  CONSTRAINT `fk_sub_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_submissions`
--

LOCK TABLES `article_submissions` WRITE;
/*!40000 ALTER TABLE `article_submissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `article_submissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `article_tags`
--

DROP TABLE IF EXISTS `article_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `article_tags` (
  `article_id` int(10) unsigned NOT NULL,
  `tag_id` int(10) unsigned NOT NULL,
  `position` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`article_id`,`tag_id`),
  KEY `idx_article_tags_tag` (`tag_id`),
  KEY `fk_at_user` (`assigned_by`),
  KEY `idx_article_tags_pos` (`article_id`,`position`),
  CONSTRAINT `fk_at_article` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_at_tag` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_at_user` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `article_tags`
--

LOCK TABLES `article_tags` WRITE;
/*!40000 ALTER TABLE `article_tags` DISABLE KEYS */;
INSERT INTO `article_tags` VALUES
(1,1,0,NULL,'2026-11-10 12:37:43'),
(2,2,0,NULL,'2026-11-10 12:37:47'),
(2,5,0,NULL,'2026-11-10 12:37:47'),
(3,3,0,NULL,'2026-11-10 12:37:47'),
(3,6,0,NULL,'2026-11-10 12:37:47'),
(3,7,0,NULL,'2026-11-10 12:37:47'),
(4,4,0,NULL,'2026-11-10 12:37:47'),
(5,5,0,NULL,'2026-11-10 12:37:47'),
(5,9,0,NULL,'2026-11-10 12:37:47'),
(6,6,0,NULL,'2026-11-10 12:37:47'),
(7,8,0,NULL,'2026-11-10 12:37:47'),
(8,3,0,NULL,'2026-11-10 12:37:47'),
(8,7,0,NULL,'2026-11-10 12:37:47'),
(9,9,0,NULL,'2026-11-10 12:37:47');
/*!40000 ALTER TABLE `article_tags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `articles`
--

DROP TABLE IF EXISTS `articles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `articles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` char(36) DEFAULT NULL,
  `slug` varchar(80) NOT NULL,
  `tag` varchar(40) NOT NULL DEFAULT 'Topic',
  `icon` varchar(40) NOT NULL DEFAULT 'standard',
  `image_url` varchar(500) DEFAULT NULL,
  `article_cover_url` varchar(500) DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `excerpt` varchar(300) NOT NULL,
  `markdown_path` varchar(500) DEFAULT NULL,
  `intro` text NOT NULL,
  `why_text` text NOT NULL,
  `physical_text` text DEFAULT NULL,
  `physio_text` text DEFAULT NULL,
  `psycho_text` text DEFAULT NULL,
  `formula_text` varchar(255) DEFAULT NULL,
  `formula_note` varchar(255) DEFAULT NULL,
  `simulator_url` varchar(255) DEFAULT NULL,
  `simulator_label` varchar(120) DEFAULT 'Open the full live simulator',
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `status` enum('draft','pending_review','changes_requested','published','rejected','archived') NOT NULL DEFAULT 'published',
  `published_at` datetime DEFAULT NULL,
  `live_revision_id` int(10) unsigned DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `notified_at` datetime DEFAULT NULL,
  `view_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `author_user_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  UNIQUE KEY `uq_articles_uuid` (`uuid`),
  KEY `idx_articles_status` (`status`,`published_at`),
  KEY `fk_articles_author` (`author_user_id`),
  FULLTEXT KEY `ft_articles_search` (`title`,`excerpt`,`intro`,`tag`),
  CONSTRAINT `fk_articles_author` FOREIGN KEY (`author_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `articles`
--

LOCK TABLES `articles` WRITE;
/*!40000 ALTER TABLE `articles` DISABLE KEYS */;
INSERT INTO `articles` VALUES
(1,NULL,'lumens','Light Level','lumens','articles/Desks_in_an_open_office_space_(Unsplash).jpg',NULL,'Lumens — Luminous Flux','The total light a fixture puts out — separate from lux, which is what actually lands on your desk.',NULL,'Luminous flux, measured in lumens (lm), is the total quantity of visible light a source emits in all directions. It\'s a property of the fixture itself, not of any particular surface — that\'s the job of lux.','Specifying by lumens first, then checking the resulting lux at the task surface, is the right order of operations — it keeps fixture selection and room layout from fighting each other.',NULL,NULL,NULL,NULL,NULL,'https://shortcircuit.company/SChools/','Open the full live simulator',1,'published','2026-11-10 12:37:31',NULL,4,NULL,0,'2026-11-10 12:37:31','2026-11-10 12:37:45',NULL),
(2,'cef3304a-dcf2-11f1-ba51-e4a8dfbc4b32','cri-what-it-tells-you','CRI','lumens',NULL,NULL,'Colour rendering index: what CRI really tells you','CRI compresses how eight pastel samples shift under a source into one number. Useful, but blind to saturated reds.',NULL,'CRI (Ra) is the average shift of eight pastel test colours. Two lamps with the same CRI can still render red skin tones very differently, so read R9 and the spectrum too. Pair it with the colour temperature (CCT) of the source.','CRI (Ra) is the average shift of eight pastel test colours. Two lamps with the same CRI can still render red skin tones very differently, so read R9 and the spectrum too. Pair it with the colour temperature (CCT) of the source.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',1,'published','2026-11-06 09:00:00',1,0,NULL,413,'2026-11-10 12:37:47','2026-11-15 17:46:21',5),
(3,'cef334f0-dcf2-11f1-ba51-e4a8dfbc4b32','reading-ugr-tables','UGR','lumens',NULL,NULL,'Reading UGR tables without getting lost','Unified glare rating predicts discomfort glare in a room. Learn which table row maps to your layout.',NULL,'The unified glare rating (UGR) depends on room size, reflectances and luminaire layout. Pick the table row that matches your room index, then compare the value against the limit in EN 12464-1 for the task.','The unified glare rating (UGR) depends on room size, reflectances and luminaire layout. Pick the table row that matches your room index, then compare the value against the limit in EN 12464-1 for the task.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',1,'published','2026-11-02 09:00:00',2,0,NULL,656,'2026-11-10 12:37:47','2026-11-15 17:52:32',3),
(4,'cef33559-dcf2-11f1-ba51-e4a8dfbc4b32','flicker-and-headaches','Flicker','lumens',NULL,NULL,'Flicker and headaches: the 100 Hz question','Why a driver that looks steady to the eye can still strain a worker over an eight hour shift.',NULL,'Flicker at 100 Hz is invisible but measurable. Ripple in the driver current modulates light output; stroboscopic effects and headaches are reported at low frequencies and deep modulation.','Flicker at 100 Hz is invisible but measurable. Ripple in the driver current modulates light output; stroboscopic effects and headaches are reported at low frequencies and deep modulation.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',1,'published','2026-10-28 09:00:00',3,0,NULL,301,'2026-11-10 12:37:47','2026-11-10 12:37:47',4),
(5,'cef33593-dcf2-11f1-ba51-e4a8dfbc4b32','choosing-cct-offices-clinics','CCT','lumens',NULL,NULL,'Choosing CCT for offices and clinics','4000 K is not always the answer. A practical table by room type.',NULL,'Colour temperature (CCT) sets the mood of a room. Offices often use 3500 to 4000 K, clinics need good colour rendering, and circadian goals can justify cooler light in the morning.','Colour temperature (CCT) sets the mood of a room. Offices often use 3500 to 4000 K, clinics need good colour rendering, and circadian goals can justify cooler light in the morning.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',1,'published','2026-10-21 09:00:00',4,0,NULL,290,'2026-11-10 12:37:47','2026-11-15 17:51:46',5),
(6,'cef335c8-dcf2-11f1-ba51-e4a8dfbc4b32','en-12464-1-plain-language','EN 12464-1','lumens',NULL,NULL,'EN 12464-1 in plain language','Maintained illuminance, uniformity and glare limits, translated into design decisions.',NULL,'EN 12464-1 sets maintained illuminance, uniformity, glare (UGR) and colour rendering requirements for indoor workplaces. This guide reads it task by task.','EN 12464-1 sets maintained illuminance, uniformity, glare (UGR) and colour rendering requirements for indoor workplaces. This guide reads it task by task.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',1,'published','2026-10-12 09:00:00',5,0,NULL,531,'2026-11-10 12:37:47','2026-11-15 17:47:32',3),
(7,'cef33601-dcf2-11f1-ba51-e4a8dfbc4b32','daylight-factor-basics','Daylight','lumens',NULL,NULL,'Daylight factor basics','How much of the sky reaches the work plane, and how to estimate it early in design.',NULL,'The daylight factor compares indoor illuminance at the work plane with the outdoor value under an overcast sky. Window size, glazing and room depth drive it.','The daylight factor compares indoor illuminance at the work plane with the outdoor value under an overcast sky. Window size, glazing and room depth drive it.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',0,'pending_review',NULL,NULL,0,NULL,0,'2026-11-10 12:37:47','2026-11-10 12:37:47',7),
(8,'cef33633-dcf2-11f1-ba51-e4a8dfbc4b32','glare-night-shifts','UGR','lumens',NULL,NULL,'Glare at night shifts','Why glare feels worse after midnight and what to do about it.',NULL,'Night workers are more sensitive to glare. Check the UGR limit and add shielding; see the reviewer note about the 22 limit.','Night workers are more sensitive to glare. Check the UGR limit and add shielding; see the reviewer note about the 22 limit.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',0,'changes_requested',NULL,NULL,0,NULL,0,'2026-11-10 12:37:47','2026-11-10 12:37:47',5),
(9,'cef33677-dcf2-11f1-ba51-e4a8dfbc4b32','circadian-lighting-myths','Circadian','lumens',NULL,NULL,'Circadian lighting myths','Separating melatonin research from marketing claims.',NULL,'Circadian lighting is often oversold. We look at what melatonin suppression research supports for offices.','Circadian lighting is often oversold. We look at what melatonin suppression research supports for offices.',NULL,NULL,NULL,NULL,NULL,NULL,'Open the full live simulator',0,'pending_review',NULL,NULL,0,NULL,0,'2026-11-10 12:37:47','2026-11-10 12:37:47',8);
/*!40000 ALTER TABLE `articles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `slug` varchar(80) NOT NULL,
  `description` varchar(300) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_name` (`name`),
  UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES
(1,'Colour','colour',NULL,1,1,'2026-11-10 12:37:43','2026-11-10 12:37:43'),
(2,'Comfort','comfort',NULL,2,1,'2026-11-10 12:37:43','2026-11-10 12:37:43'),
(3,'Health','health',NULL,3,1,'2026-11-10 12:37:43','2026-11-10 12:37:43'),
(4,'Standard','standard',NULL,4,1,'2026-11-10 12:37:43','2026-11-10 12:37:43'),
(5,'Guide','guide',NULL,5,1,'2026-11-10 12:37:43','2026-11-10 12:37:43');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `category_suggestions`
--

DROP TABLE IF EXISTS `category_suggestions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `category_suggestions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `article_id` int(10) unsigned NOT NULL,
  `suggested_by` int(10) unsigned DEFAULT NULL,
  `category_id` int(10) unsigned DEFAULT NULL,
  `new_name` varchar(60) DEFAULT NULL,
  `status` enum('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  `decided_by` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_note` varchar(300) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cs_status` (`status`),
  KEY `idx_cs_article` (`article_id`),
  KEY `fk_cs_user` (`suggested_by`),
  KEY `fk_cs_category` (`category_id`),
  KEY `fk_cs_decider` (`decided_by`),
  CONSTRAINT `fk_cs_article` FOREIGN KEY (`article_id`) REFERENCES `articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cs_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cs_decider` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cs_user` FOREIGN KEY (`suggested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `category_suggestions`
--

LOCK TABLES `category_suggestions` WRITE;
/*!40000 ALTER TABLE `category_suggestions` DISABLE KEYS */;
INSERT INTO `category_suggestions` VALUES
(1,9,8,NULL,'Research','pending',NULL,NULL,NULL,'2026-11-10 12:37:47');
/*!40000 ALTER TABLE `category_suggestions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `community_posts`
--

DROP TABLE IF EXISTS `community_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `community_posts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `kind` enum('answer','reply') NOT NULL DEFAULT 'answer',
  `parent_id` int(10) unsigned DEFAULT NULL,
  `root_id` int(10) unsigned DEFAULT NULL,
  `depth` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `body` text NOT NULL,
  `score` int(11) NOT NULL DEFAULT 0,
  `is_accepted` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('visible','hidden') NOT NULL DEFAULT 'visible',
  `hidden_by` varchar(120) DEFAULT NULL,
  `hidden_at` datetime DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_post_topic` (`topic_id`,`kind`,`status`),
  KEY `idx_post_root` (`root_id`),
  KEY `idx_post_parent` (`parent_id`),
  KEY `idx_post_user` (`user_id`,`created_at`),
  CONSTRAINT `fk_cpost_topic` FOREIGN KEY (`topic_id`) REFERENCES `discussion_topics` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cpost_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `community_posts`
--

LOCK TABLES `community_posts` WRITE;
/*!40000 ALTER TABLE `community_posts` DISABLE KEYS */;
/*!40000 ALTER TABLE `community_posts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `community_votes`
--

DROP TABLE IF EXISTS `community_votes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `community_votes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `target_type` enum('topic','post') NOT NULL,
  `target_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `value` tinyint(4) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vote` (`target_type`,`target_id`,`user_id`),
  KEY `idx_vote_user` (`user_id`),
  CONSTRAINT `fk_cvote_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `community_votes`
--

LOCK TABLES `community_votes` WRITE;
/*!40000 ALTER TABLE `community_votes` DISABLE KEYS */;
/*!40000 ALTER TABLE `community_votes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contact_messages`
--

DROP TABLE IF EXISTS `contact_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_messages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `company` varchar(160) DEFAULT NULL,
  `message` text NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `emailed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_contact_created` (`created_at`),
  KEY `idx_contact_read` (`is_read`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contact_messages`
--

LOCK TABLES `contact_messages` WRITE;
/*!40000 ALTER TABLE `contact_messages` DISABLE KEYS */;
INSERT INTO `contact_messages` VALUES
(1,'ahmed abubakr','ahmedabubakr148@gmail.com','Short circuit company','dgdgdgdg','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0 Safari/537.36',0,'2026-11-15 17:48:01','2026-11-15 17:47:54');
/*!40000 ALTER TABLE `contact_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `content_views`
--

DROP TABLE IF EXISTS `content_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `content_views` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `content_type` varchar(20) NOT NULL,
  `content_id` int(10) unsigned NOT NULL,
  `visitor_hash` char(64) NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_content_device` (`content_type`,`content_id`,`visitor_hash`),
  KEY `idx_content_views_content` (`content_type`,`content_id`),
  KEY `idx_content_views_user` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `content_views`
--

LOCK TABLES `content_views` WRITE;
/*!40000 ALTER TABLE `content_views` DISABLE KEYS */;
INSERT INTO `content_views` VALUES
(1,'article',5,'a1ea6bb9b8d0f7bd0f81070b923b537f7cf6171bd6aa483df6bba8d4c1b9e456',NULL,'2026-11-13 22:43:15'),
(2,'article',2,'626b477325d2ac0b584d6fb0e35860b6e0e8ac1e6d17889964fd231c9d386469',9,'2026-11-15 17:46:21'),
(3,'article',6,'626b477325d2ac0b584d6fb0e35860b6e0e8ac1e6d17889964fd231c9d386469',9,'2026-11-15 17:47:32'),
(6,'article',5,'626b477325d2ac0b584d6fb0e35860b6e0e8ac1e6d17889964fd231c9d386469',9,'2026-11-15 17:51:46'),
(8,'article',3,'626b477325d2ac0b584d6fb0e35860b6e0e8ac1e6d17889964fd231c9d386469',NULL,'2026-11-15 17:52:32'),
(9,'topic',2,'619f25f8815afd1264ca3c7d8dbb10cdf90610126bab61e6406b98526fc8fb09',NULL,'2026-12-21 11:43:02');
/*!40000 ALTER TABLE `content_views` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `discussion_topics`
--

DROP TABLE IF EXISTS `discussion_topics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `discussion_topics` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(160) NOT NULL,
  `slug` varchar(190) NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'General',
  `body` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reject_reason` varchar(300) DEFAULT NULL,
  `decided_by` varchar(120) DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `view_count` int(10) unsigned NOT NULL DEFAULT 0,
  `score` int(11) NOT NULL DEFAULT 0,
  `answer_count` int(10) unsigned NOT NULL DEFAULT 0,
  `accepted_post_id` int(10) unsigned DEFAULT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `last_activity_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_topic_slug` (`slug`),
  KEY `idx_status` (`status`),
  KEY `idx_user` (`user_id`),
  KEY `idx_topic_activity` (`status`,`last_activity_at`),
  KEY `idx_topic_score` (`status`,`score`),
  CONSTRAINT `fk_topic_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `discussion_topics`
--

LOCK TABLES `discussion_topics` WRITE;
/*!40000 ALTER TABLE `discussion_topics` DISABLE KEYS */;
INSERT INTO `discussion_topics` VALUES
(1,6,'How do you verify flicker on site?','verify-flicker-on-site','General','Which meter do you use, and at what sampling rate?','approved',NULL,NULL,NULL,'2026-11-10 12:37:47','2026-12-21 11:42:59',0,0,0,NULL,0,'2026-11-10 12:37:47'),
(2,6,'UGR 19 or 22 in open offices?','ugr-19-or-22','General','We are debating the limit for a new open plan floor.','approved',NULL,NULL,NULL,'2026-11-10 12:37:47','2026-12-21 11:43:02',1,0,0,NULL,0,'2026-11-10 12:37:47');
/*!40000 ALTER TABLE `discussion_topics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `event_images`
--

DROP TABLE IF EXISTS `event_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `event_images` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int(10) unsigned NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `caption` varchar(200) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `event_images_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `event_images`
--

LOCK TABLES `event_images` WRITE;
/*!40000 ALTER TABLE `event_images` DISABLE KEYS */;
/*!40000 ALTER TABLE `event_images` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `events`
--

DROP TABLE IF EXISTS `events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `events` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) NOT NULL,
  `year` year(4) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `view_count` int(10) unsigned NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `events`
--

LOCK TABLES `events` WRITE;
/*!40000 ALTER TABLE `events` DISABLE KEYS */;
INSERT INTO `events` VALUES
(1,'LedEXPO 1',2023,'Short Circuit Company booth at LedEXPO — 2023 edition.',1,0,1,'2026-11-10 12:37:30'),
(2,'LedEXPO 2',2024,'Short Circuit Company booth at LedEXPO — 2024 edition.',1,0,2,'2026-11-10 12:37:30'),
(3,'LedEXPO 3',2025,'Short Circuit Company booth at LedEXPO — 2025 edition.',1,0,3,'2026-11-10 12:37:30');
/*!40000 ALTER TABLE `events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempts` (
  `throttle_key` char(64) NOT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `first_at` datetime NOT NULL DEFAULT current_timestamp(),
  `locked_until` datetime DEFAULT NULL,
  PRIMARY KEY (`throttle_key`),
  KEY `idx_la_first` (`first_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
INSERT INTO `login_attempts` VALUES
('006f79b5dc628825f59c926dc57a1c21c44b986c6dca62574b9ffbfa3215e2b4',3,'2026-11-13 23:06:59',NULL),
('20d1d28709f49b2867b9699a15f14682627146af5c3408b180a7b9c5f503f3fe',3,'2026-11-13 23:06:59',NULL),
('670504761c6a8c64f0b3fe8c57071bd489730cc0ac1960b31d7973177f29ba47',1,'2026-11-14 17:19:20',NULL),
('9dc8db73d45c3ace141b09f6b661e226f08578f55c775c2a267c01ebf2013c57',1,'2026-11-14 17:19:20',NULL);
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permission_audit_log`
--

DROP TABLE IF EXISTS `permission_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permission_audit_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` int(10) unsigned DEFAULT NULL,
  `target_user_id` int(10) unsigned DEFAULT NULL,
  `target_role_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(40) NOT NULL COMMENT 'role_created, role_deleted, grant_added, grant_removed, user_role_added, override_set ...',
  `permission_slug` varchar(80) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pal_actor` (`actor_user_id`),
  KEY `idx_pal_target` (`target_user_id`),
  KEY `idx_pal_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permission_audit_log`
--

LOCK TABLES `permission_audit_log` WRITE;
/*!40000 ALTER TABLE `permission_audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `permission_audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(80) NOT NULL,
  `resource` varchar(40) GENERATED ALWAYS AS (substring_index(`slug`,'.',1)) VIRTUAL,
  `action` varchar(40) GENERATED ALWAYS AS (substring_index(`slug`,'.',-1)) VIRTUAL,
  `label` varchar(120) NOT NULL,
  `group_name` varchar(40) NOT NULL,
  `is_sensitive` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'shown with a warning in the dashboard',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_slug` (`slug`),
  KEY `idx_permissions_group` (`group_name`,`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=73 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES
(1,'admin.access','admin','access','Open the admin dashboard','Dashboard',0,1),
(2,'articles.view_own','articles','view_own','See own articles (any status)','Articles',0,10),
(3,'articles.view_any','articles','view_any','See everyone\'s articles incl. pending','Articles',0,11),
(4,'articles.create','articles','create','Write / submit articles','Articles',0,12),
(5,'articles.update_own','articles','update_own','Edit own articles','Articles',0,13),
(6,'articles.update_any','articles','update_any','Edit any article','Articles',0,14),
(7,'articles.delete_own','articles','delete_own','Delete own articles','Articles',0,15),
(8,'articles.delete_any','articles','delete_any','Delete any article','Articles',1,16),
(9,'articles.review','articles','review','Review submissions (approve / request changes / reject)','Articles',0,17),
(10,'articles.publish','articles','publish','Publish without review (incl. edits to live articles)','Articles',1,18),
(11,'articles.categorize','articles','categorize','Change categories of any article','Articles',0,19),
(12,'articles.notify_subscribers','articles','notify_subscribers','Email subscribers about an article','Articles',0,20),
(13,'categories.view','categories','view','See categories in the dashboard','Categories',0,30),
(14,'categories.create','categories','create','Create categories','Categories',0,31),
(15,'categories.update','categories','update','Rename / reorder / disable categories','Categories',0,32),
(16,'categories.delete','categories','delete','Delete categories','Categories',1,33),
(17,'categories.suggest','categories','suggest','Suggest a category on an article','Categories',0,34),
(18,'categories.review_suggestions','categories','review_suggestions','Accept / reject category suggestions','Categories',0,35),
(19,'tags.view','tags','view','See tags in the dashboard','Tags',0,40),
(20,'tags.create','tags','create','Create new tags','Tags',0,41),
(21,'tags.update','tags','update','Rename / edit tags','Tags',0,42),
(22,'tags.delete','tags','delete','Delete tags','Tags',1,43),
(23,'tags.merge','tags','merge','Merge tags','Tags',0,44),
(24,'topics.create','topics','create','Post community topics','Community',0,50),
(25,'topics.update_own','topics','update_own','Edit own topics','Community',0,51),
(26,'topics.update_any','topics','update_any','Edit any topic','Community',0,52),
(27,'topics.delete_own','topics','delete_own','Delete own topics','Community',0,53),
(28,'topics.delete_any','topics','delete_any','Delete any topic','Community',1,54),
(29,'topics.moderate','topics','moderate','Accept / reject topics','Community',0,55),
(30,'topics.publish','topics','publish','Topics publish without review','Community',1,56),
(31,'comments.create','comments','create','Write comments','Community',0,60),
(32,'comments.delete_own','comments','delete_own','Delete own comments','Community',0,61),
(33,'comments.delete_any','comments','delete_any','Delete any comment','Community',0,62),
(34,'standards.view','standards','view','See standards','Standards',0,70),
(35,'standards.create','standards','create','Create standards','Standards',0,71),
(36,'standards.update','standards','update','Edit standards','Standards',0,72),
(37,'standards.delete','standards','delete','Delete standards','Standards',1,73),
(38,'terms.view','terms','view','See terminology matrix','Standards',0,74),
(39,'terms.create','terms','create','Create terminology rows','Standards',0,75),
(40,'terms.update','terms','update','Edit terminology rows','Standards',0,76),
(41,'terms.delete','terms','delete','Delete terminology rows','Standards',1,77),
(42,'tools.view','tools','view','See tools','Tools',0,80),
(43,'tools.create','tools','create','Create tools','Tools',0,81),
(44,'tools.update','tools','update','Edit tools','Tools',0,82),
(45,'tools.delete','tools','delete','Delete tools','Tools',1,83),
(46,'events.view','events','view','See events','Events',0,90),
(47,'events.create','events','create','Create events','Events',0,91),
(48,'events.update','events','update','Edit events and photos','Events',0,92),
(49,'events.delete','events','delete','Delete events','Events',1,93),
(50,'contacts.view','contacts','view','Read Contact Us messages','Contacts',0,100),
(51,'contacts.delete','contacts','delete','Delete Contact Us messages','Contacts',1,101),
(52,'users.view','users','view','See user accounts','Users',0,110),
(53,'users.create','users','create','Create user accounts','Users',0,111),
(54,'users.update','users','update','Edit user accounts','Users',0,112),
(55,'users.delete','users','delete','Delete user accounts','Users',1,113),
(56,'users.assign_roles','users','assign_roles','Give / remove roles on users','Users',1,114),
(57,'users.assign_permissions','users','assign_permissions','Set custom per-user permissions','Users',1,115),
(58,'roles.view','roles','view','See roles and their permissions','Roles',0,120),
(59,'roles.create','roles','create','Create roles','Roles',1,121),
(60,'roles.update','roles','update','Rename / edit roles','Roles',1,122),
(61,'roles.delete','roles','delete','Delete roles','Roles',1,123),
(62,'roles.manage_permissions','roles','manage_permissions','Change which permissions a role has','Roles',1,124),
(63,'audit.view','audit','view','View audit logs','System',0,130),
(64,'audit.export','audit','export','Export audit logs','System',0,131),
(65,'settings.view','settings','view','See site settings','System',0,132),
(66,'settings.update','settings','update','Change site settings','System',1,133),
(67,'api_keys.view','api_keys','view','See API keys','API',0,140),
(68,'api_keys.create','api_keys','create','Create API keys','API',1,141),
(69,'api_keys.revoke','api_keys','revoke','Revoke API keys','API',1,142),
(70,'community.answer','community','answer','Answer questions and reply in Community','Community',0,20),
(71,'community.vote','community','vote','Vote on questions, answers and replies','Community',0,21),
(72,'community.moderate_posts','community','moderate_posts','Hide/restore answers and replies, lock questions, accept any answer','Community',1,22);
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reviewer_category_scopes`
--

DROP TABLE IF EXISTS `reviewer_category_scopes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reviewer_category_scopes` (
  `user_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`user_id`,`category_id`),
  KEY `fk_rcs_category` (`category_id`),
  CONSTRAINT `fk_rcs_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rcs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reviewer_category_scopes`
--

LOCK TABLES `reviewer_category_scopes` WRITE;
/*!40000 ALTER TABLE `reviewer_category_scopes` DISABLE KEYS */;
INSERT INTO `reviewer_category_scopes` VALUES
(4,1),
(4,3);
/*!40000 ALTER TABLE `reviewer_category_scopes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_grants`
--

DROP TABLE IF EXISTS `role_grants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_grants` (
  `role_id` int(10) unsigned NOT NULL,
  `permission_id` int(10) unsigned NOT NULL,
  `granted_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `idx_rg_permission` (`permission_id`),
  KEY `fk_rg_user` (`granted_by`),
  CONSTRAINT `fk_rg_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rg_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rg_user` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_grants`
--

LOCK TABLES `role_grants` WRITE;
/*!40000 ALTER TABLE `role_grants` DISABLE KEYS */;
INSERT INTO `role_grants` VALUES
(1,1,NULL,'2026-11-10 12:37:44'),
(1,2,NULL,'2026-11-10 12:37:44'),
(1,3,NULL,'2026-11-10 12:37:44'),
(1,4,NULL,'2026-11-10 12:37:44'),
(1,5,NULL,'2026-11-10 12:37:44'),
(1,6,NULL,'2026-11-10 12:37:44'),
(1,7,NULL,'2026-11-10 12:37:44'),
(1,8,NULL,'2026-11-10 12:37:44'),
(1,9,NULL,'2026-11-10 12:37:44'),
(1,10,NULL,'2026-11-10 12:37:44'),
(1,11,NULL,'2026-11-10 12:37:44'),
(1,12,NULL,'2026-11-10 12:37:44'),
(1,13,NULL,'2026-11-10 12:37:44'),
(1,14,NULL,'2026-11-10 12:37:44'),
(1,15,NULL,'2026-11-10 12:37:44'),
(1,16,NULL,'2026-11-10 12:37:44'),
(1,17,NULL,'2026-11-10 12:37:44'),
(1,18,NULL,'2026-11-10 12:37:44'),
(1,19,NULL,'2026-11-10 12:37:44'),
(1,20,NULL,'2026-11-10 12:37:44'),
(1,21,NULL,'2026-11-10 12:37:44'),
(1,22,NULL,'2026-11-10 12:37:44'),
(1,23,NULL,'2026-11-10 12:37:44'),
(1,24,NULL,'2026-11-10 12:37:44'),
(1,25,NULL,'2026-11-10 12:37:44'),
(1,26,NULL,'2026-11-10 12:37:44'),
(1,27,NULL,'2026-11-10 12:37:44'),
(1,28,NULL,'2026-11-10 12:37:44'),
(1,29,NULL,'2026-11-10 12:37:44'),
(1,30,NULL,'2026-11-10 12:37:44'),
(1,31,NULL,'2026-11-10 12:37:44'),
(1,32,NULL,'2026-11-10 12:37:44'),
(1,33,NULL,'2026-11-10 12:37:44'),
(1,34,NULL,'2026-11-10 12:37:44'),
(1,35,NULL,'2026-11-10 12:37:44'),
(1,36,NULL,'2026-11-10 12:37:44'),
(1,37,NULL,'2026-11-10 12:37:44'),
(1,38,NULL,'2026-11-10 12:37:44'),
(1,39,NULL,'2026-11-10 12:37:44'),
(1,40,NULL,'2026-11-10 12:37:44'),
(1,41,NULL,'2026-11-10 12:37:44'),
(1,42,NULL,'2026-11-10 12:37:44'),
(1,43,NULL,'2026-11-10 12:37:44'),
(1,44,NULL,'2026-11-10 12:37:44'),
(1,45,NULL,'2026-11-10 12:37:44'),
(1,46,NULL,'2026-11-10 12:37:44'),
(1,47,NULL,'2026-11-10 12:37:44'),
(1,48,NULL,'2026-11-10 12:37:44'),
(1,49,NULL,'2026-11-10 12:37:44'),
(1,50,NULL,'2026-11-10 12:37:44'),
(1,51,NULL,'2026-11-10 12:37:44'),
(1,52,NULL,'2026-11-10 12:37:44'),
(1,53,NULL,'2026-11-10 12:37:44'),
(1,54,NULL,'2026-11-10 12:37:44'),
(1,55,NULL,'2026-11-10 12:37:44'),
(1,56,NULL,'2026-11-10 12:37:44'),
(1,57,NULL,'2026-11-10 12:37:44'),
(1,58,NULL,'2026-11-10 12:37:44'),
(1,59,NULL,'2026-11-10 12:37:44'),
(1,60,NULL,'2026-11-10 12:37:44'),
(1,61,NULL,'2026-11-10 12:37:44'),
(1,62,NULL,'2026-11-10 12:37:44'),
(1,63,NULL,'2026-11-10 12:37:44'),
(1,64,NULL,'2026-11-10 12:37:44'),
(1,65,NULL,'2026-11-10 12:37:44'),
(1,66,NULL,'2026-11-10 12:37:44'),
(1,67,NULL,'2026-11-10 12:37:44'),
(1,68,NULL,'2026-11-10 12:37:44'),
(1,69,NULL,'2026-11-10 12:37:44'),
(1,70,NULL,'2026-12-21 11:42:59'),
(1,71,NULL,'2026-12-21 11:42:59'),
(1,72,NULL,'2026-12-21 11:42:59'),
(2,1,NULL,'2026-11-10 12:37:44'),
(2,2,NULL,'2026-11-10 12:37:44'),
(2,3,NULL,'2026-11-10 12:37:44'),
(2,4,NULL,'2026-11-10 12:37:44'),
(2,5,NULL,'2026-11-10 12:37:44'),
(2,6,NULL,'2026-11-10 12:37:44'),
(2,7,NULL,'2026-11-10 12:37:44'),
(2,8,NULL,'2026-11-10 12:37:44'),
(2,9,NULL,'2026-11-10 12:37:44'),
(2,10,NULL,'2026-11-10 12:37:44'),
(2,11,NULL,'2026-11-10 12:37:44'),
(2,12,NULL,'2026-11-10 12:37:44'),
(2,13,NULL,'2026-11-10 12:37:44'),
(2,14,NULL,'2026-11-10 12:37:44'),
(2,15,NULL,'2026-11-10 12:37:44'),
(2,16,NULL,'2026-11-10 12:37:44'),
(2,17,NULL,'2026-11-10 12:37:44'),
(2,18,NULL,'2026-11-10 12:37:44'),
(2,19,NULL,'2026-11-10 12:37:44'),
(2,20,NULL,'2026-11-10 12:37:44'),
(2,21,NULL,'2026-11-10 12:37:44'),
(2,22,NULL,'2026-11-10 12:37:44'),
(2,23,NULL,'2026-11-10 12:37:44'),
(2,24,NULL,'2026-11-10 12:37:44'),
(2,25,NULL,'2026-11-10 12:37:44'),
(2,26,NULL,'2026-11-10 12:37:44'),
(2,27,NULL,'2026-11-10 12:37:44'),
(2,28,NULL,'2026-11-10 12:37:44'),
(2,29,NULL,'2026-11-10 12:37:44'),
(2,30,NULL,'2026-11-10 12:37:44'),
(2,31,NULL,'2026-11-10 12:37:44'),
(2,32,NULL,'2026-11-10 12:37:44'),
(2,33,NULL,'2026-11-10 12:37:44'),
(2,34,NULL,'2026-11-10 12:37:44'),
(2,35,NULL,'2026-11-10 12:37:44'),
(2,36,NULL,'2026-11-10 12:37:44'),
(2,37,NULL,'2026-11-10 12:37:44'),
(2,38,NULL,'2026-11-10 12:37:44'),
(2,39,NULL,'2026-11-10 12:37:44'),
(2,40,NULL,'2026-11-10 12:37:44'),
(2,41,NULL,'2026-11-10 12:37:44'),
(2,42,NULL,'2026-11-10 12:37:44'),
(2,43,NULL,'2026-11-10 12:37:44'),
(2,44,NULL,'2026-11-10 12:37:44'),
(2,45,NULL,'2026-11-10 12:37:44'),
(2,46,NULL,'2026-11-10 12:37:44'),
(2,47,NULL,'2026-11-10 12:37:44'),
(2,48,NULL,'2026-11-10 12:37:44'),
(2,49,NULL,'2026-11-10 12:37:44'),
(2,50,NULL,'2026-11-10 12:37:44'),
(2,51,NULL,'2026-11-10 12:37:44'),
(2,52,NULL,'2026-11-10 12:37:44'),
(2,53,NULL,'2026-11-10 12:37:44'),
(2,54,NULL,'2026-11-10 12:37:44'),
(2,55,NULL,'2026-11-10 12:37:44'),
(2,56,NULL,'2026-11-10 12:37:44'),
(2,58,NULL,'2026-11-10 12:37:44'),
(2,63,NULL,'2026-11-10 12:37:44'),
(2,64,NULL,'2026-11-10 12:37:44'),
(2,65,NULL,'2026-11-10 12:37:44'),
(2,66,NULL,'2026-11-10 12:37:44'),
(2,70,NULL,'2026-12-21 11:42:59'),
(2,71,NULL,'2026-12-21 11:42:59'),
(2,72,NULL,'2026-12-21 11:42:59'),
(3,1,NULL,'2026-11-10 12:37:45'),
(3,2,NULL,'2026-11-10 12:37:45'),
(3,3,NULL,'2026-11-10 12:37:45'),
(3,4,NULL,'2026-11-10 12:37:45'),
(3,5,NULL,'2026-11-10 12:37:45'),
(3,6,NULL,'2026-11-10 12:37:45'),
(3,7,NULL,'2026-11-10 12:37:45'),
(3,9,NULL,'2026-11-10 12:37:45'),
(3,10,NULL,'2026-11-10 12:37:45'),
(3,11,NULL,'2026-11-10 12:37:45'),
(3,12,NULL,'2026-11-10 12:37:45'),
(3,13,NULL,'2026-11-10 12:37:45'),
(3,17,NULL,'2026-11-10 12:37:45'),
(3,18,NULL,'2026-11-10 12:37:45'),
(3,19,NULL,'2026-11-10 12:37:45'),
(3,20,NULL,'2026-11-10 12:37:45'),
(3,21,NULL,'2026-11-10 12:37:45'),
(3,23,NULL,'2026-11-10 12:37:45'),
(3,24,NULL,'2026-11-10 12:37:45'),
(3,25,NULL,'2026-11-10 12:37:45'),
(3,27,NULL,'2026-11-10 12:37:45'),
(3,31,NULL,'2026-11-10 12:37:45'),
(3,32,NULL,'2026-11-10 12:37:45'),
(3,33,NULL,'2026-11-10 12:37:45'),
(3,70,NULL,'2026-12-21 11:42:59'),
(3,71,NULL,'2026-12-21 11:42:59'),
(4,1,NULL,'2026-11-10 12:37:45'),
(4,3,NULL,'2026-11-10 12:37:45'),
(4,9,NULL,'2026-11-10 12:37:45'),
(4,11,NULL,'2026-11-10 12:37:45'),
(4,13,NULL,'2026-11-10 12:37:45'),
(4,18,NULL,'2026-11-10 12:37:45'),
(4,19,NULL,'2026-11-10 12:37:45'),
(4,20,NULL,'2026-11-10 12:37:45'),
(4,31,NULL,'2026-11-10 12:37:45'),
(4,32,NULL,'2026-11-10 12:37:45'),
(5,2,NULL,'2026-11-10 12:37:45'),
(5,4,NULL,'2026-11-10 12:37:45'),
(5,5,NULL,'2026-11-10 12:37:45'),
(5,13,NULL,'2026-11-10 12:37:45'),
(5,17,NULL,'2026-11-10 12:37:45'),
(5,19,NULL,'2026-11-10 12:37:45'),
(5,24,NULL,'2026-11-10 12:37:45'),
(5,31,NULL,'2026-11-10 12:37:45'),
(5,32,NULL,'2026-11-10 12:37:45'),
(5,70,NULL,'2026-12-21 11:42:59'),
(5,71,NULL,'2026-12-21 11:42:59'),
(6,2,NULL,'2026-11-10 12:37:45'),
(6,4,NULL,'2026-11-10 12:37:45'),
(6,5,NULL,'2026-11-10 12:37:45'),
(6,13,NULL,'2026-11-10 12:37:45'),
(6,17,NULL,'2026-11-10 12:37:45'),
(6,19,NULL,'2026-11-10 12:37:45'),
(6,24,NULL,'2026-11-10 12:37:45'),
(6,31,NULL,'2026-11-10 12:37:45'),
(6,32,NULL,'2026-11-10 12:37:45'),
(6,70,NULL,'2026-12-21 11:42:59'),
(6,71,NULL,'2026-12-21 11:42:59'),
(7,2,NULL,'2026-11-10 12:37:45'),
(7,4,NULL,'2026-11-10 12:37:45'),
(7,5,NULL,'2026-11-10 12:37:45'),
(7,7,NULL,'2026-11-10 12:37:45'),
(7,13,NULL,'2026-11-10 12:37:45'),
(7,17,NULL,'2026-11-10 12:37:45'),
(7,19,NULL,'2026-11-10 12:37:45'),
(7,24,NULL,'2026-11-10 12:37:45'),
(7,25,NULL,'2026-11-10 12:37:45'),
(7,27,NULL,'2026-11-10 12:37:45'),
(7,31,NULL,'2026-11-10 12:37:45'),
(7,32,NULL,'2026-11-10 12:37:45'),
(7,70,NULL,'2026-12-21 11:42:59'),
(7,71,NULL,'2026-12-21 11:42:59'),
(8,13,NULL,'2026-11-10 12:37:45'),
(8,19,NULL,'2026-11-10 12:37:45'),
(8,24,NULL,'2026-11-10 12:37:45'),
(8,31,NULL,'2026-11-10 12:37:45'),
(8,32,NULL,'2026-11-10 12:37:45'),
(8,70,NULL,'2026-12-21 11:42:59'),
(8,71,NULL,'2026-12-21 11:42:59'),
(9,2,NULL,'2026-11-10 12:37:45'),
(9,4,NULL,'2026-11-10 12:37:45'),
(9,5,NULL,'2026-11-10 12:37:45'),
(9,10,NULL,'2026-11-10 12:37:45'),
(9,13,NULL,'2026-11-10 12:37:45'),
(9,17,NULL,'2026-11-10 12:37:45'),
(9,19,NULL,'2026-11-10 12:37:45'),
(9,24,NULL,'2026-11-10 12:37:45'),
(9,29,NULL,'2026-11-10 12:37:45'),
(9,30,NULL,'2026-11-10 12:37:45'),
(9,31,NULL,'2026-11-10 12:37:45'),
(9,32,NULL,'2026-11-10 12:37:45'),
(9,70,NULL,'2026-12-21 11:42:59'),
(9,71,NULL,'2026-12-21 11:42:59'),
(9,72,NULL,'2026-12-21 11:42:59');
/*!40000 ALTER TABLE `role_grants` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions` (
  `role` varchar(20) NOT NULL,
  `can_post_topics` tinyint(1) NOT NULL DEFAULT 0,
  `can_moderate_topics` tinyint(1) NOT NULL DEFAULT 0,
  `auto_publish_topics` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `can_post_articles` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES
('admin',1,1,1,'2026-11-10 12:37:42',1),
('client',1,0,0,'2026-11-10 12:37:28',0),
('employee',1,0,0,'2026-11-10 12:37:42',1),
('leader',1,0,0,'2026-11-10 12:37:42',1);
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(40) NOT NULL,
  `name` varchar(80) NOT NULL,
  `description` varchar(300) DEFAULT NULL,
  `level` smallint(5) unsigned NOT NULL DEFAULT 10 COMMENT 'higher = more powerful; nobody can manage a role at or above their own level',
  `is_system` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'built-in roles cannot be deleted',
  `is_superuser` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'bypasses permission checks (only super_admin)',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`),
  UNIQUE KEY `uq_roles_name` (`name`),
  KEY `fk_roles_creator` (`created_by`),
  CONSTRAINT `fk_roles_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES
(1,'super_admin','Super Admin','Everything, always. Manages roles and permissions.',100,1,1,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(2,'admin','Admin','Runs the site day to day. Cannot edit roles or per-user permissions.',90,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(3,'editor','Editor','Writes, edits, reviews and publishes articles.',70,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(4,'reviewer','Reviewer','Reviews submissions and sets category and tags.',60,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(5,'leader','Leader','Site account: leader (as before the upgrade).',40,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(6,'employee','Employee (SC)','Site account: Short Circuit employee (as before the upgrade).',30,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(7,'author','Author','Writes articles and topics that go through review.',20,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(8,'client','Client','Site account: client (as before the upgrade).',10,1,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44'),
(9,'high_board_member','High Board (site account)','Former public accounts that had role \"admin\". Same powers as before, but no dashboard access.',45,0,0,NULL,'2026-11-10 12:37:44','2026-11-10 12:37:44');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_settings`
--

DROP TABLE IF EXISTS `site_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `site_settings` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` varchar(500) NOT NULL DEFAULT '',
  `value_type` enum('bool','int','string') NOT NULL DEFAULT 'string',
  `label` varchar(160) NOT NULL DEFAULT '',
  `description` varchar(300) NOT NULL DEFAULT '',
  `group_name` varchar(40) NOT NULL DEFAULT 'general',
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_settings`
--

LOCK TABLES `site_settings` WRITE;
/*!40000 ALTER TABLE `site_settings` DISABLE KEYS */;
INSERT INTO `site_settings` VALUES
('api.jwt_ttl_minutes','15','int','API access-token lifetime (minutes)','Lifetime of the short-lived JWT issued in exchange for an API key.','api',NULL,'2026-11-10 12:37:43'),
('categories.max_per_article','1','int','Categories per article','1 = a single category per article; higher = an article may belong to several categories.','categories',NULL,'2026-11-10 12:37:43'),
('categories.required_for_publish','1','bool','Category required to publish','An article cannot go live until a reviewer has assigned at least one category.','categories',NULL,'2026-11-10 12:37:43'),
('categories.suggestions_enabled','1','bool','Authors can suggest a category','Shows a category suggestion field on the article form; a reviewer accepts or ignores it.','categories',NULL,'2026-11-10 12:37:43'),
('community.articles_enabled','1','bool','Community article submissions','Off = signed-in users cannot submit articles and the submit pages return 404 (existing articles stay live).','community',NULL,'2026-11-14 20:31:10'),
('community.topics_enabled','1','bool','Community topics enabled','Off = the community topics pages, links, sitemap entries and submit forms disappear (data is kept).','community',NULL,'2026-11-14 20:31:09'),
('review.edits_need_review','1','bool','Edits to live articles need review','When on, users without articles.publish create a pending edit request; the live article stays unchanged until it is approved.','review',NULL,'2026-11-10 12:37:43'),
('review.self_review_allowed','0','bool','Reviewers may review own articles','Normally off: the author of an article can never approve it.','review',NULL,'2026-11-10 12:37:43'),
('tags.max_per_article','8','int','Maximum tags per article','An article cannot have more tags than this.','tags',NULL,'2026-11-10 12:37:43'),
('tags.min_per_article','1','int','Minimum tags per article','An article cannot be submitted or published with fewer tags than this.','tags',NULL,'2026-11-10 12:37:43'),
('tags.mode','free','string','Tag mode','free = authors can type new tags; controlled = authors may only pick existing tags (new tags need the tags.create permission).','tags',NULL,'2026-11-10 12:37:43'),
('tags.suggestions_enabled','1','bool','Suggest tags while writing','Fast keyword-based suggestions (no AI service involved).','tags',NULL,'2026-11-10 12:37:43');
/*!40000 ALTER TABLE `site_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `standard_terms`
--

DROP TABLE IF EXISTS `standard_terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `standard_terms` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `parameter` varchar(60) NOT NULL,
  `en_12464` varchar(160) DEFAULT NULL,
  `iso_8995` varchar(160) DEFAULT NULL,
  `ansi_ies` varchar(160) DEFAULT NULL,
  `well_v2` varchar(160) DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `standard_terms`
--

LOCK TABLES `standard_terms` WRITE;
/*!40000 ALTER TABLE `standard_terms` DISABLE KEYS */;
INSERT INTO `standard_terms` VALUES
(1,'CCT','Tc / Correlated Colour Temperature','Correlated Colour Temp (Tc)','CCT / Chromaticity (Duv)','CCT / m-EDI',1,1),
(2,'CRI','Ra / General Index','Ra / General Colour Index','CRI (Ra), TM-30 (Rf, Rg)','CRI (Ra), R9, TM-30',1,2),
(3,'Flicker','Pst LM & SVM','TLA (Temporal Light Artefacts)','Percent Flicker, Flicker Index, IEEE 1789','Percent Flicker, SVM, Pst LM',1,3),
(4,'Glare','UGR (UGRL) & Luminance Limits','UGR / UGRL','VCP, DGP, UGR','UGR (≤16 or ≤19) & Luminance Caps',1,4),
(5,'Lux','Em, Ev, Ez','Em (Maintained Illuminance)','E / Foot-candles (fc) or Lux (lx)','Illuminance (lx), EML, m-EDI',1,5),
(6,'Lumen','Φ / Luminous Efficacy','Φ / Luminous Flux','Φ / Lumens (lm)','Luminous Output / Flux',1,6);
/*!40000 ALTER TABLE `standard_terms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `standards`
--

DROP TABLE IF EXISTS `standards`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `standards` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(60) NOT NULL,
  `name` varchar(160) NOT NULL,
  `region` varchar(80) DEFAULT NULL,
  `description` text NOT NULL,
  `official_url` varchar(255) DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `standards`
--

LOCK TABLES `standards` WRITE;
/*!40000 ALTER TABLE `standards` DISABLE KEYS */;
/*!40000 ALTER TABLE `standards` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tag_follows`
--

DROP TABLE IF EXISTS `tag_follows`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tag_follows` (
  `user_id` int(10) unsigned NOT NULL,
  `tag_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`tag_id`),
  KEY `idx_tag_follows_tag` (`tag_id`),
  CONSTRAINT `fk_tf_tag` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tf_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tag_follows`
--

LOCK TABLES `tag_follows` WRITE;
/*!40000 ALTER TABLE `tag_follows` DISABLE KEYS */;
/*!40000 ALTER TABLE `tag_follows` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tags`
--

DROP TABLE IF EXISTS `tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tags` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(40) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `keywords` varchar(500) DEFAULT NULL COMMENT 'comma-separated synonyms used by the keyword suggester',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tags_name` (`name`),
  UNIQUE KEY `uq_tags_slug` (`slug`),
  KEY `fk_tags_creator` (`created_by`),
  CONSTRAINT `fk_tags_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tags`
--

LOCK TABLES `tags` WRITE;
/*!40000 ALTER TABLE `tags` DISABLE KEYS */;
INSERT INTO `tags` VALUES
(1,'Light Level','light-level',NULL,1,NULL,'2026-11-10 12:37:43','2026-11-10 12:37:43'),
(2,'CRI','cri','colour rendering,color rendering,ra',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(3,'UGR','ugr','unified glare rating,glare rating',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(4,'Flicker','flicker','ripple,pwm,stroboscopic',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(5,'CCT','cct','colour temperature,color temperature,kelvin',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(6,'EN 12464-1','en-12464-1','12464',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(7,'Glare','glare','dazzle',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(8,'Daylight','daylight','daylight factor,window',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47'),
(9,'Circadian','circadian','melatonin,biological',1,NULL,'2026-11-10 12:37:47','2026-11-10 12:37:47');
/*!40000 ALTER TABLE `tags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tools`
--

DROP TABLE IF EXISTS `tools`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tools` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `description` varchar(500) NOT NULL,
  `url` varchar(255) DEFAULT NULL,
  `icon` varchar(40) NOT NULL DEFAULT 'standard',
  `image_url` varchar(500) DEFAULT NULL,
  `is_external` tinyint(1) NOT NULL DEFAULT 1,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tools`
--

LOCK TABLES `tools` WRITE;
/*!40000 ALTER TABLE `tools` DISABLE KEYS */;
/*!40000 ALTER TABLE `tools` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `topic_categories`
--

DROP TABLE IF EXISTS `topic_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `topic_categories` (
  `topic_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`topic_id`,`category_id`),
  KEY `idx_tc_category` (`category_id`),
  KEY `fk_tc_user` (`assigned_by`),
  CONSTRAINT `fk_tc_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_tc_topic` FOREIGN KEY (`topic_id`) REFERENCES `discussion_topics` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tc_user` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `topic_categories`
--

LOCK TABLES `topic_categories` WRITE;
/*!40000 ALTER TABLE `topic_categories` DISABLE KEYS */;
/*!40000 ALTER TABLE `topic_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `topic_subscriptions`
--

DROP TABLE IF EXISTS `topic_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `topic_subscriptions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `topic` varchar(60) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_topic` (`user_id`,`topic`),
  CONSTRAINT `fk_topic_sub_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `topic_subscriptions`
--

LOCK TABLES `topic_subscriptions` WRITE;
/*!40000 ALTER TABLE `topic_subscriptions` DISABLE KEYS */;
INSERT INTO `topic_subscriptions` VALUES
(1,9,'CRI','2026-11-15 17:50:31'),
(2,9,'CCT','2026-11-15 17:51:49');
/*!40000 ALTER TABLE `topic_subscriptions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `topic_tags`
--

DROP TABLE IF EXISTS `topic_tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `topic_tags` (
  `topic_id` int(10) unsigned NOT NULL,
  `tag_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`topic_id`,`tag_id`),
  KEY `idx_tt_tag` (`tag_id`),
  CONSTRAINT `fk_tt_tag` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tt_topic` FOREIGN KEY (`topic_id`) REFERENCES `discussion_topics` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `topic_tags`
--

LOCK TABLES `topic_tags` WRITE;
/*!40000 ALTER TABLE `topic_tags` DISABLE KEYS */;
/*!40000 ALTER TABLE `topic_tags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_overrides`
--

DROP TABLE IF EXISTS `user_overrides`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_overrides` (
  `user_id` int(10) unsigned NOT NULL,
  `permission_id` int(10) unsigned NOT NULL,
  `effect` enum('allow','deny') NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `granted_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`,`permission_id`),
  KEY `idx_uo_permission` (`permission_id`),
  KEY `idx_uo_expires` (`expires_at`),
  KEY `fk_uo_by` (`granted_by`),
  CONSTRAINT `fk_uo_by` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_uo_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_uo_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_overrides`
--

LOCK TABLES `user_overrides` WRITE;
/*!40000 ALTER TABLE `user_overrides` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_overrides` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_roles`
--

DROP TABLE IF EXISTS `user_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_roles` (
  `user_id` int(10) unsigned NOT NULL,
  `role_id` int(10) unsigned NOT NULL,
  `assigned_by` int(10) unsigned DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `idx_ur_role` (`role_id`),
  KEY `fk_ur_by` (`assigned_by`),
  CONSTRAINT `fk_ur_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ur_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  CONSTRAINT `fk_ur_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_roles`
--

LOCK TABLES `user_roles` WRITE;
/*!40000 ALTER TABLE `user_roles` DISABLE KEYS */;
INSERT INTO `user_roles` VALUES
(1,1,NULL,'2026-11-10 12:37:45'),
(2,1,NULL,'2026-11-10 12:37:47'),
(3,3,NULL,'2026-11-10 12:37:47'),
(4,4,NULL,'2026-11-10 12:37:47'),
(5,7,NULL,'2026-11-10 12:37:47'),
(6,8,NULL,'2026-11-10 12:37:47'),
(7,7,NULL,'2026-11-10 12:37:47'),
(8,7,NULL,'2026-11-10 12:37:47'),
(9,8,NULL,'2026-11-15 17:47:21');
/*!40000 ALTER TABLE `user_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `role` enum('client','employee','leader','admin') NOT NULL DEFAULT 'client',
  `is_preapproved` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `password_hash` varchar(255) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `profession` varchar(40) DEFAULT NULL,
  `profession_other` varchar(120) DEFAULT NULL,
  `company` varchar(160) DEFAULT NULL,
  `is_subscribed` tinyint(1) NOT NULL DEFAULT 1,
  `unsubscribe_token` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `username` varchar(190) DEFAULT NULL,
  `job_title` varchar(120) DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL,
  `invite_token_hash` varchar(64) DEFAULT NULL,
  `invite_expires_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `legacy_admin_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `unsubscribe_token` (`unsubscribe_token`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_legacy_admin` (`legacy_admin_id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'admin','admin@admin.invalid','client',0,1,'$2b$10$pcF1XBSdq24oqUkRg8yXv..higwn1Gzohru36/T1rWnhL.saPT0p6',NULL,NULL,NULL,NULL,0,'f299997f336dd1d4052030be1f02dc095db13500708773219ca0261117a39faa','2026-11-10 12:37:28','admin',NULL,'2026-11-10 12:37:28',NULL,NULL,NULL,1),
(2,'Bakr','demo.super@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'cd91bf7da12d22b45dd460fd0910ebc8','2026-11-10 12:37:47','demo.super',NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,4),
(3,'Omar Nabil','demo.editor@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'cc9cc13448688b4ace0549d543a07bc9','2026-11-10 12:37:47','demo.editor',NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,2),
(4,'Dr. Mona Adel','demo.reviewer@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'912e09e3e07f25b6d437c800d1a759a4','2026-11-10 12:37:47','demo.reviewer',NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,3),
(5,'Sara Hassan','demo.author@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'efe3b57e8509d28fb56e70020e0c2de6','2026-11-10 12:37:47',NULL,NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,NULL),
(6,'Layla Hassan','demo.client@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'e71b485e52478bc5f194e916f6bed57f','2026-11-10 12:37:47',NULL,NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,NULL),
(7,'Khaled Samir','demo.khaled@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'16676ed12d3cd931aaee15321088d8aa','2026-11-10 12:37:47',NULL,NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,NULL),
(8,'Nour Ali','demo.nour@demo.invalid','client',0,1,'!demo',NULL,NULL,NULL,NULL,1,'caa478e28a4384468114bd19fbbfa1d6','2026-11-10 12:37:47',NULL,NULL,'2026-11-10 12:37:47',NULL,NULL,NULL,NULL),
(9,'ahmed abubakr','ahmedabubakr148@gmail.com','client',0,1,'$2y$12$Y/xYNmkCbOAL.dfqOPIsx.NX.2QG3b0BVTvZWXYbuCZKh10ehxBsu','+201113284597','other','CEO','Short circuit company',1,'39f441696eb3fedb95611df8faf587e8614119b698ad0f29','2026-11-15 17:47:21',NULL,NULL,NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_users_default_role AFTER INSERT ON users FOR EACH ROW
  INSERT IGNORE INTO user_roles (user_id, role_id)
  SELECT NEW.id, r.id FROM roles r WHERE r.slug = IF(NEW.role = 'admin', 'high_board_member', NEW.role) 
*/;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Temporary table structure for view `v_articles_missing_categories`
--

DROP TABLE IF EXISTS `v_articles_missing_categories`;
/*!50001 DROP VIEW IF EXISTS `v_articles_missing_categories`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_articles_missing_categories` AS SELECT
 NULL AS `id`,
 NULL AS `slug`,
 NULL AS `title`,
 NULL AS `legacy_tag`,
 NULL AS `is_published` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_articles_missing_tags`
--

DROP TABLE IF EXISTS `v_articles_missing_tags`;
/*!50001 DROP VIEW IF EXISTS `v_articles_missing_tags`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_articles_missing_tags` AS SELECT
 NULL AS `id`,
 NULL AS `slug`,
 NULL AS `title`,
 NULL AS `legacy_tag`,
 NULL AS `is_published` */;
SET character_set_client = @saved_cs_client;

--
-- Temporary table structure for view `v_review_queue`
--

DROP TABLE IF EXISTS `v_review_queue`;
/*!50001 DROP VIEW IF EXISTS `v_review_queue`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_review_queue` AS SELECT
 NULL AS `revision_id`,
 NULL AS `article_id`,
 NULL AS `revision_no`,
 NULL AS `is_initial`,
 NULL AS `submitted_at`,
 NULL AS `title`,
 NULL AS `author_user_id`,
 NULL AS `article_status` */;
SET character_set_client = @saved_cs_client;

--
-- Final view structure for view `v_articles_missing_categories`
--

/*!50001 DROP VIEW IF EXISTS `v_articles_missing_categories`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_articles_missing_categories` AS select `a`.`id` AS `id`,`a`.`slug` AS `slug`,`a`.`title` AS `title`,`a`.`tag` AS `legacy_tag`,`a`.`is_published` AS `is_published` from (`articles` `a` left join `article_categories` `ac` on(`ac`.`article_id` = `a`.`id`)) where `ac`.`article_id` is null */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_articles_missing_tags`
--

/*!50001 DROP VIEW IF EXISTS `v_articles_missing_tags`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_articles_missing_tags` AS select `a`.`id` AS `id`,`a`.`slug` AS `slug`,`a`.`title` AS `title`,`a`.`tag` AS `legacy_tag`,`a`.`is_published` AS `is_published` from (`articles` `a` left join `article_tags` `atg` on(`atg`.`article_id` = `a`.`id`)) where `atg`.`article_id` is null */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;

--
-- Final view structure for view `v_review_queue`
--

/*!50001 DROP VIEW IF EXISTS `v_review_queue`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_review_queue` AS select `r`.`id` AS `revision_id`,`r`.`article_id` AS `article_id`,`r`.`revision_no` AS `revision_no`,`r`.`is_initial` AS `is_initial`,`r`.`submitted_at` AS `submitted_at`,`r`.`title` AS `title`,`r`.`author_user_id` AS `author_user_id`,`a`.`status` AS `article_status` from (`article_revisions` `r` join `articles` `a` on(`a`.`id` = `r`.`article_id`)) where `r`.`status` = 'pending' */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-21 11:47:26
