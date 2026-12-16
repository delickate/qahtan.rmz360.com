
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `accounts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('asset','liability','equity','income','expense') COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` int DEFAULT NULL,
  `is_group` tinyint(1) DEFAULT '0',
  `sub_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `system_key` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `branch_id` int DEFAULT NULL,
  `cost_centre_id` int DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  UNIQUE KEY `system_key` (`system_key`),
  KEY `ix_acc_parent` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `allocations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `against_voucher_id` int NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_al_v` (`voucher_id`),
  KEY `ix_al_a` (`against_voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch_id` int DEFAULT NULL,
  `action` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entity_id` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `details` json DEFAULT NULL,
  `pc_name` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_audit_entity` (`entity`,`entity_id`),
  KEY `ix_audit_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `branches` (
  `id` int NOT NULL AUTO_INCREMENT,
  `company_id` int NOT NULL,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `phone` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trn` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT 'UAE',
  `emirate` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cash_account_id` int DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `companies` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `phone` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fax` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trn` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `logo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `base_currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `cost_centres` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `currencies` (
  `code` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `symbol` varchar(8) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rate` decimal(18,6) NOT NULL DEFAULT '1.000000',
  `is_base` tinyint(1) DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `custom_fields` (
  `id` int NOT NULL AUTO_INCREMENT,
  `division_code` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `field_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `field_type` enum('text','number','date','select','textarea','checkbox') COLLATE utf8mb4_unicode_ci DEFAULT 'text',
  `options` text COLLATE utf8mb4_unicode_ci,
  `is_searchable` tinyint(1) DEFAULT '0',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cf` (`division_code`,`field_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `dismantle_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `dismantle_id` int NOT NULL,
  `item_kind` enum('metal','product') COLLATE utf8mb4_unicode_ci NOT NULL,
  `product_id` int DEFAULT NULL,
  `metal_type_id` int DEFAULT NULL,
  `purity_id` int DEFAULT NULL,
  `purity` decimal(6,1) DEFAULT NULL,
  `gross_wt` decimal(14,3) DEFAULT '0.000',
  `pure_wt` decimal(14,3) DEFAULT '0.000',
  `pcs` decimal(12,3) DEFAULT '0.000',
  `carat` decimal(12,3) DEFAULT '0.000',
  `value` decimal(18,2) DEFAULT '0.00',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `dismantles` (
  `id` int NOT NULL AUTO_INCREMENT,
  `doc_no` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `doc_date` date NOT NULL,
  `fy_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `product_id` int NOT NULL,
  `original_cost` decimal(18,2) DEFAULT '0.00',
  `recovered_value` decimal(18,2) DEFAULT '0.00',
  `wastage_wt` decimal(14,3) DEFAULT '0.000',
  `wastage_value` decimal(18,2) DEFAULT '0.00',
  `charges` decimal(18,2) DEFAULT '0.00',
  `charges_party_id` int DEFAULT NULL,
  `loss_value` decimal(18,2) DEFAULT '0.00',
  `voucher_id` int DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_no` (`doc_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `divisions` (
  `code` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `has_codes` tinyint(1) DEFAULT '1',
  `has_picture` tinyint(1) DEFAULT '1',
  `inventory_account_id` int DEFAULT NULL,
  `sales_account_id` int DEFAULT NULL,
  `cogs_account_id` int DEFAULT NULL,
  `cost_centre_id` int DEFAULT NULL,
  `sort_order` int DEFAULT '0',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `doc_series` (
  `voucher_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `fy_id` int NOT NULL,
  `last_no` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`voucher_type`,`fy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `einvoice_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `action` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `einv_id` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_einv` (`voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `employees` (
  `id` int NOT NULL AUTO_INCREMENT,
  `emp_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `branch_id` int DEFAULT NULL,
  `department` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `designation` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nationality` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `phone` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passport_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passport_expiry` date DEFAULT NULL,
  `emirates_id` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emirates_id_expiry` date DEFAULT NULL,
  `visa_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `visa_expiry` date DEFAULT NULL,
  `labour_card_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `labour_card_expiry` date DEFAULT NULL,
  `basic_salary` decimal(18,2) DEFAULT '0.00',
  `allowances` decimal(18,2) DEFAULT '0.00',
  `bank_name` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `iban` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','on_leave','resigned','terminated') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `emp_code` (`emp_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `financial_years` (
  `id` int NOT NULL AUTO_INCREMENT,
  `company_id` int NOT NULL,
  `name` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `status` enum('open','closed') COLLATE utf8mb4_unicode_ci DEFAULT 'open',
  `closed_at` datetime DEFAULT NULL,
  `closed_by` int DEFAULT NULL,
  `closing_voucher_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fy` (`company_id`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `fixings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `fix_type` enum('purchase','sale') COLLATE utf8mb4_unicode_ci NOT NULL,
  `party_id` int NOT NULL,
  `metal_type_id` int NOT NULL,
  `fixed_wt` decimal(14,3) NOT NULL,
  `rate` decimal(18,4) NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `related_voucher_id` int DEFAULT NULL,
  `status` enum('active','cancelled') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `cancelled_by` int DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_fix` (`party_id`,`metal_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `gl_entries` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `voucher_id` int DEFAULT NULL,
  `voucher_type` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voucher_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entry_date` date NOT NULL,
  `fy_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `account_id` int NOT NULL,
  `debit` decimal(18,2) DEFAULT '0.00',
  `credit` decimal(18,2) DEFAULT '0.00',
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `fc_debit` decimal(18,2) DEFAULT '0.00',
  `fc_credit` decimal(18,2) DEFAULT '0.00',
  `metal_type_id` int DEFAULT NULL,
  `metal_debit` decimal(14,3) DEFAULT '0.000',
  `metal_credit` decimal(14,3) DEFAULT '0.000',
  `cost_centre_id` int DEFAULT NULL,
  `party_id` int DEFAULT NULL,
  `narration` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_opening` tinyint(1) DEFAULT '0',
  `is_closing` tinyint(1) DEFAULT '0',
  `cancelled` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_gl_acc` (`account_id`,`entry_date`),
  KEY `ix_gl_v` (`voucher_id`),
  KEY `ix_gl_date` (`entry_date`),
  KEY `ix_gl_branch` (`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `job_card_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `job_card_id` int NOT NULL,
  `item_kind` enum('metal','product','labour','metal_return') COLLATE utf8mb4_unicode_ci NOT NULL,
  `product_id` int DEFAULT NULL,
  `metal_type_id` int DEFAULT NULL,
  `purity_id` int DEFAULT NULL,
  `purity` decimal(6,1) DEFAULT NULL,
  `metal_form` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `charge_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `worker_id` int DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pcs` decimal(12,3) DEFAULT '0.000',
  `gross_wt` decimal(14,3) DEFAULT '0.000',
  `pure_wt` decimal(14,3) DEFAULT '0.000',
  `carat` decimal(12,3) DEFAULT '0.000',
  `rate` decimal(18,4) DEFAULT '0.0000',
  `cost` decimal(18,2) DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `ix_jci` (`job_card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `job_cards` (
  `id` int NOT NULL AUTO_INCREMENT,
  `job_no` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `job_date` date NOT NULL,
  `fy_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `cost_centre_id` int DEFAULT NULL,
  `product_code` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_id` int DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `job_type` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_id` int DEFAULT NULL,
  `goldsmith_id` int DEFAULT NULL,
  `setter_id` int DEFAULT NULL,
  `metal_type_id` int DEFAULT NULL,
  `purity` decimal(6,1) DEFAULT NULL,
  `finished_gross_wt` decimal(14,3) DEFAULT '0.000',
  `finished_net_wt` decimal(14,3) DEFAULT '0.000',
  `finished_stone_wt` decimal(12,3) DEFAULT '0.000',
  `metal_cost` decimal(18,2) DEFAULT '0.00',
  `diamond_cost` decimal(18,2) DEFAULT '0.00',
  `stone_cost` decimal(18,2) DEFAULT '0.00',
  `other_cost` decimal(18,2) DEFAULT '0.00',
  `labour_cost` decimal(18,2) DEFAULT '0.00',
  `total_cost` decimal(18,2) DEFAULT '0.00',
  `tag_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tag_amount` decimal(18,2) DEFAULT '0.00',
  `tag_price` decimal(18,2) DEFAULT '0.00',
  `selling_price` decimal(18,2) DEFAULT '0.00',
  `picture_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','in_progress','completed','cancelled') COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `issue_voucher_id` int DEFAULT NULL,
  `complete_voucher_id` int DEFAULT NULL,
  `entered_by` int DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `job_no` (`job_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `locations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `branch_id` int NOT NULL,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'store',
  `responsible_user_id` int DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loc` (`branch_id`,`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `lookups` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `division_code` char(1) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_lookup` (`type`,`value`,`division_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `metal_movements` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `voucher_id` int DEFAULT NULL,
  `voucher_type` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voucher_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `line_id` int DEFAULT NULL,
  `job_card_id` int DEFAULT NULL,
  `move_date` date NOT NULL,
  `fy_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `location_id` int DEFAULT NULL,
  `party_id` int DEFAULT NULL,
  `metal_type_id` int NOT NULL,
  `purity_id` int DEFAULT NULL,
  `purity` decimal(6,1) NOT NULL,
  `metal_form` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'scrap',
  `direction` tinyint NOT NULL,
  `gross_wt` decimal(14,3) DEFAULT '0.000',
  `pure_wt` decimal(14,3) DEFAULT '0.000',
  `rate` decimal(18,4) DEFAULT '0.0000',
  `value` decimal(18,2) DEFAULT '0.00',
  `movement_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reversed` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_mm` (`metal_type_id`,`branch_id`,`move_date`),
  KEY `ix_mm_v` (`voucher_id`),
  KEY `ix_mm_job` (`job_card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `metal_purities` (
  `id` int NOT NULL AUTO_INCREMENT,
  `metal_type_id` int NOT NULL,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `std_purity` decimal(6,1) NOT NULL,
  `min_purity` decimal(6,1) NOT NULL,
  `max_purity` decimal(6,1) NOT NULL,
  `is_scrap` tinyint(1) DEFAULT '0',
  `sort_order` int DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pur` (`metal_type_id`,`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `metal_rates` (
  `id` int NOT NULL AUTO_INCREMENT,
  `metal_type_id` int NOT NULL,
  `rate_date` date NOT NULL,
  `rate` decimal(14,4) NOT NULL,
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_mr` (`metal_type_id`,`rate_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `metal_types` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT 'GMS',
  `inventory_account_id` int DEFAULT NULL,
  `sales_account_id` int DEFAULT NULL,
  `cogs_account_id` int DEFAULT NULL,
  `purchase_account_id` int DEFAULT NULL,
  `current_rate` decimal(14,4) DEFAULT '0.0000',
  `is_active` tinyint(1) DEFAULT '1',
  `sort_order` int DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `parties` (
  `id` int NOT NULL AUTO_INCREMENT,
  `account_id` int NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `party_type` enum('customer','supplier','both','worker') COLLATE utf8mb4_unicode_ci NOT NULL,
  `worker_role` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `country` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT 'UAE',
  `emirate` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mobile` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `trn` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vat_registered` tinyint(1) DEFAULT '0',
  `trn_verified` tinyint(1) DEFAULT '0',
  `is_foreign` tinyint(1) DEFAULT '0',
  `is_walkin` tinyint(1) DEFAULT '0',
  `customer_class` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'retail',
  `credit_limit` decimal(18,2) DEFAULT '0.00',
  `payment_terms` int DEFAULT '0',
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `branch_id` int DEFAULT NULL,
  `contact_person` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `id_number` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nationality` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `ring_size` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `birthday` date DEFAULT NULL,
  `anniversary` date DEFAULT NULL,
  `marketing_consent` tinyint(1) DEFAULT '0',
  `id_expiry` date DEFAULT NULL,
  `id_copy_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `risk_rating` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT 'low',
  `bank_name` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_account_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_iban` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_swift` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bank_pending` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `account_id` (`account_id`),
  UNIQUE KEY `code` (`code`),
  KEY `ix_party_name` (`name`),
  KEY `ix_party_trn` (`trn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `payment_methods` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` enum('cash','bank','card','cheque','pdc','other','metal') COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_id` int DEFAULT NULL,
  `commission_pct` decimal(6,3) DEFAULT '0.000',
  `is_active` tinyint(1) DEFAULT '1',
  `sort_order` int DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `pdcs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `direction` enum('receipt','issue') COLLATE utf8mb4_unicode_ci NOT NULL,
  `party_id` int DEFAULT NULL,
  `branch_id` int NOT NULL,
  `cheque_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cheque_date` date NOT NULL,
  `bank_name` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(18,2) NOT NULL,
  `bank_account_id` int DEFAULT NULL,
  `status` enum('pending','deposited','cleared','bounced','cancelled','returned') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `status_date` date DEFAULT NULL,
  `settle_voucher_id` int DEFAULT NULL,
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_pdc` (`status`,`cheque_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `product_attachments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT 'image',
  `title` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_pa` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `products` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `division_code` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cost_centre_id` int DEFAULT NULL,
  `category` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `brand` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `product_type` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `item_condition` enum('new','second_hand') COLLATE utf8mb4_unicode_ci DEFAULT 'new',
  `origin` enum('purchased','manufactured','opening','imported','consignment_in') COLLATE utf8mb4_unicode_ci DEFAULT 'purchased',
  `is_object_of_art` tinyint(1) DEFAULT '0',
  `metal_type_id` int DEFAULT NULL,
  `purity` decimal(6,1) DEFAULT NULL,
  `gross_wt` decimal(14,3) DEFAULT '0.000',
  `net_wt` decimal(14,3) DEFAULT '0.000',
  `stone_wt` decimal(12,3) DEFAULT '0.000',
  `diamond_wt` decimal(12,3) DEFAULT '0.000',
  `colorstone_wt` decimal(12,3) DEFAULT '0.000',
  `carat_wt` decimal(12,3) DEFAULT '0.000',
  `pcs` int DEFAULT '1',
  `certificate_no` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `laboratory` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `certificate_date` date DEFAULT NULL,
  `serial_no` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `model_no` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `supplier_id` int DEFAULT NULL,
  `purchase_invoice_no` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cost` decimal(18,2) DEFAULT '0.00',
  `tag_description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tag_amount` decimal(18,2) DEFAULT '0.00',
  `selling_amount` decimal(18,2) DEFAULT '0.00',
  `tag_price` decimal(18,2) DEFAULT '0.00',
  `branch_id` int DEFAULT NULL,
  `location_id` int DEFAULT NULL,
  `expected_return_date` date DEFAULT NULL,
  `picture_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `barcode` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `status` enum('draft','available','reserved','sold','consignment','in_manufacturing','in_transit','returned','damaged','dismantled','consumed') COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `ownership` enum('own','consignment_in') COLLATE utf8mb4_unicode_ci DEFAULT 'own',
  `consignee_id` int DEFAULT NULL,
  `job_card_id` int DEFAULT NULL,
  `attrs` json DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `ix_prod_div` (`division_code`,`status`),
  KEY `ix_prod_cert` (`certificate_no`),
  KEY `ix_prod_serial` (`serial_no`),
  KEY `ix_prod_barcode` (`barcode`),
  KEY `ix_prod_branch` (`branch_id`),
  FULLTEXT KEY `ft_prod` (`description`,`tag_description`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` int NOT NULL,
  `perm` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`role_id`,`perm`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `roles` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `approval_limit` decimal(18,2) DEFAULT '0.00',
  `is_system` tinyint(1) DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `schema_meta` (
  `k` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `v` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `services` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `default_rate` decimal(18,2) DEFAULT '0.00',
  `income_account_id` int DEFAULT NULL,
  `expense_account_id` int DEFAULT NULL,
  `service_kind` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT 'general',
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `settings` (
  `k` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `v` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `voucher_id` int DEFAULT NULL,
  `voucher_type` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voucher_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `line_id` int DEFAULT NULL,
  `job_card_id` int DEFAULT NULL,
  `move_date` date NOT NULL,
  `fy_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `location_id` int DEFAULT NULL,
  `party_id` int DEFAULT NULL,
  `direction` tinyint NOT NULL,
  `pcs` decimal(12,3) DEFAULT '0.000',
  `weight` decimal(14,3) DEFAULT '0.000',
  `carat` decimal(12,3) DEFAULT '0.000',
  `cost` decimal(18,2) DEFAULT '0.00',
  `amount` decimal(18,2) DEFAULT '0.00',
  `status_after` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prev_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prev_branch_id` int DEFAULT NULL,
  `prev_consignee_id` int DEFAULT NULL,
  `reversed` tinyint(1) DEFAULT '0',
  `movement_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_sm_p` (`product_id`,`move_date`),
  KEY `ix_sm_v` (`voucher_id`),
  KEY `ix_sm_date` (`move_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `stock_verification_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `verification_id` int NOT NULL,
  `product_id` int NOT NULL,
  `scanned_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_svi` (`verification_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `stock_verifications` (
  `id` int NOT NULL AUTO_INCREMENT,
  `doc_no` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verify_date` date NOT NULL,
  `branch_id` int NOT NULL,
  `division_code` char(1) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('open','closed') COLLATE utf8mb4_unicode_ci DEFAULT 'open',
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `tax_categories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` enum('standard','zero','exempt','rcm','oos','import_rcm') COLLATE utf8mb4_unicode_ci NOT NULL,
  `rate` decimal(6,3) DEFAULT '0.000',
  `invoice_wording` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vat_return_box` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `tax_overrides` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `line_id` int DEFAULT NULL,
  `original_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revised_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `approved_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `tax_rules` (
  `id` int NOT NULL AUTO_INCREMENT,
  `priority` int NOT NULL DEFAULT '100',
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `txn_scope` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `line_kind` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `divisions` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `metal_forms` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `purity_min` decimal(6,1) DEFAULT NULL,
  `purity_max` decimal(6,1) DEFAULT NULL,
  `party_registered` enum('any','yes','no') COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `party_foreign` enum('any','yes','no') COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `tax_code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `effective_from` date DEFAULT NULL,
  `effective_to` date DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `user_branches` (
  `user_id` int NOT NULL,
  `branch_id` int NOT NULL,
  PRIMARY KEY (`user_id`,`branch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `pc_name` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `login_at` datetime DEFAULT NULL,
  `logout_at` datetime DEFAULT NULL,
  `last_seen` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role_id` int NOT NULL,
  `all_branches` tinyint(1) DEFAULT '0',
  `default_branch_id` int DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `must_change_password` tinyint(1) DEFAULT '0',
  `security_question` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `security_answer_hash` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `approval_pin_hash` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `failed_attempts` int DEFAULT '0',
  `locked_until` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `voucher_lines` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `line_no` int NOT NULL,
  `line_kind` enum('product','metal','service','account','charge') COLLATE utf8mb4_unicode_ci NOT NULL,
  `product_id` int DEFAULT NULL,
  `division_code` char(1) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `metal_type_id` int DEFAULT NULL,
  `purity_id` int DEFAULT NULL,
  `purity` decimal(6,1) DEFAULT NULL,
  `metal_form` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `service_id` int DEFAULT NULL,
  `account_id` int DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pcs` decimal(12,3) DEFAULT '0.000',
  `gross_wt` decimal(14,3) DEFAULT '0.000',
  `net_wt` decimal(14,3) DEFAULT '0.000',
  `pure_wt` decimal(14,3) DEFAULT '0.000',
  `stone_wt` decimal(12,3) DEFAULT '0.000',
  `carat` decimal(12,3) DEFAULT '0.000',
  `rate_basis` enum('lump','pcs','gram','pure','carat') COLLATE utf8mb4_unicode_ci DEFAULT 'lump',
  `rate` decimal(18,4) DEFAULT '0.0000',
  `metal_amount` decimal(18,2) DEFAULT '0.00',
  `making_rate` decimal(18,4) DEFAULT '0.0000',
  `making_amount` decimal(18,2) DEFAULT '0.00',
  `amount` decimal(18,2) DEFAULT '0.00',
  `discount` decimal(18,2) DEFAULT '0.00',
  `taxable` decimal(18,2) DEFAULT '0.00',
  `tax_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tax_kind` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vat_rate` decimal(6,3) DEFAULT '0.000',
  `vat_amount` decimal(18,2) DEFAULT '0.00',
  `rcm_amount` decimal(18,2) DEFAULT '0.00',
  `tax_overridden` tinyint(1) DEFAULT '0',
  `total` decimal(18,2) DEFAULT '0.00',
  `cost` decimal(18,2) DEFAULT '0.00',
  `debit` decimal(18,2) DEFAULT '0.00',
  `credit` decimal(18,2) DEFAULT '0.00',
  `cost_centre_id` int DEFAULT NULL,
  `source_line_id` int DEFAULT NULL,
  `returned_pcs` decimal(12,3) DEFAULT '0.000',
  `returned_wt` decimal(14,3) DEFAULT '0.000',
  `remarks` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `extra` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_vl_v` (`voucher_id`),
  KEY `ix_vl_p` (`product_id`),
  KEY `ix_vl_src` (`source_line_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `voucher_payments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_id` int NOT NULL,
  `method_id` int NOT NULL,
  `account_id` int DEFAULT NULL,
  `amount` decimal(18,2) NOT NULL,
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `exchange_rate` decimal(18,6) DEFAULT '1.000000',
  `base_amount` decimal(18,2) DEFAULT '0.00',
  `cheque_no` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cheque_date` date DEFAULT NULL,
  `bank_name` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pdc_id` int DEFAULT NULL,
  `metal_type_id` int DEFAULT NULL,
  `purity` decimal(6,1) DEFAULT NULL,
  `weight` decimal(14,3) DEFAULT '0.000',
  `commission` decimal(18,2) DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `ix_vp` (`voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `voucher_types` (
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `menu_group` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prefix` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tax_scope` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'none',
  `party_kind` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'any',
  `is_return` tinyint(1) DEFAULT '0',
  `return_of` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `footer_wording` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requires_approval` tinyint(1) DEFAULT '0',
  `allowed_lines` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT 'product,metal,service',
  `is_active` tinyint(1) DEFAULT '1',
  `sort_order` int DEFAULT '0',
  `shortcut` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `vouchers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `voucher_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `voucher_no` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `voucher_date` date NOT NULL,
  `fy_id` int NOT NULL,
  `branch_id` int NOT NULL,
  `to_branch_id` int DEFAULT NULL,
  `party_id` int DEFAULT NULL,
  `party_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `party_address` text COLLATE utf8mb4_unicode_ci,
  `party_phone` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `party_trn` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `party_registered` tinyint(1) DEFAULT '0',
  `party_country` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT 'AED',
  `exchange_rate` decimal(18,6) DEFAULT '1.000000',
  `salesperson_id` int DEFAULT NULL,
  `cost_centre_id` int DEFAULT NULL,
  `reference` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supplier_invoice_no` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supplier_invoice_date` date DEFAULT NULL,
  `payment_terms` int DEFAULT '0',
  `due_date` date DEFAULT NULL,
  `narration` text COLLATE utf8mb4_unicode_ci,
  `gross_total` decimal(18,2) DEFAULT '0.00',
  `discount_total` decimal(18,2) DEFAULT '0.00',
  `taxable_total` decimal(18,2) DEFAULT '0.00',
  `vat_total` decimal(18,2) DEFAULT '0.00',
  `rcm_total` decimal(18,2) DEFAULT '0.00',
  `exempt_total` decimal(18,2) DEFAULT '0.00',
  `zero_total` decimal(18,2) DEFAULT '0.00',
  `charges_total` decimal(18,2) DEFAULT '0.00',
  `round_off` decimal(18,2) DEFAULT '0.00',
  `net_total` decimal(18,2) DEFAULT '0.00',
  `paid_total` decimal(18,2) DEFAULT '0.00',
  `base_net_total` decimal(18,2) DEFAULT '0.00',
  `metal_type_id` int DEFAULT NULL,
  `metal_weight` decimal(14,3) DEFAULT '0.000',
  `status` enum('draft','posted','cancelled','reversed') COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `approval_status` enum('none','pending','approved','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'none',
  `approved_by` int DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `posted_by` int DEFAULT NULL,
  `posted_at` datetime DEFAULT NULL,
  `linked_voucher_id` int DEFAULT NULL,
  `converted_voucher_id` int DEFAULT NULL,
  `reversal_of_id` int DEFAULT NULL,
  `footer_wording` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `transfer_status` enum('none','in_transit','received','returned') COLLATE utf8mb4_unicode_ci DEFAULT 'none',
  `received_by` int DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `extra` json DEFAULT NULL,
  `einv_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'not_sent',
  `einv_id` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_voucher` (`voucher_type`,`voucher_no`),
  KEY `ix_v_date` (`voucher_date`),
  KEY `ix_v_party` (`party_id`),
  KEY `ix_v_branch` (`branch_id`),
  KEY `ix_v_link` (`linked_voucher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

