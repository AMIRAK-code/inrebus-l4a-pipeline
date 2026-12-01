-- Dussmann Moodle: custom tables outside Moodle's own schema (structure only, no data).
-- Provided by the platform owner, 1 Dec 2026. These tables have NO mdl_ prefix (except two legacy ones),
-- so Moodle's $DB table helpers cannot reach them; read them with raw SQL that names the table directly.

CREATE TABLE `aux_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` varchar(45) NOT NULL,
  `text` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `aux_log_task` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `task` varchar(30) NOT NULL,
  `message` varchar(200) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_UNIQUE` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_archived_courses_users` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `id_course` int(11) NOT NULL COMMENT 'corrisponde al campo id presente nella tabella erp_courses',
  `userid` int(11) NOT NULL COMMENT 'corrisponde al campo userid presente nella tabella erp_user_update',
  `planid` int(11) NOT NULL,
  `enroldate` timestamp NOT NULL,
  `completiondate` timestamp NULL DEFAULT NULL,
  `passed` varchar(2) DEFAULT 'NO',
  `raw_time` varchar(20) DEFAULT NULL,
  `notifydate` timestamp NULL DEFAULT NULL,
  `manual_enrolment` tinyint(1) DEFAULT NULL,
  `provincia` varchar(5) DEFAULT '',
  `regione` varchar(5) DEFAULT '',
  `archivedate` timestamp NULL DEFAULT NULL,
  `archivereason` varchar(5) DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_courses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `coursecode` varchar(100) NOT NULL,
  `courseid` bigint(20) NOT NULL COMMENT 'corrisponde al campo id presente nella tabella mdl_course',
  `with_test` tinyint(1) DEFAULT NULL,
  `duration` varchar(10) NOT NULL,
  `masteryscore` smallint(6) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_courses_scoes_to_check` (
  `id_course` int(11) NOT NULL COMMENT 'corrisponde al campo id presente nella tabella erp_courses',
  `scoid` varchar(100) NOT NULL COMMENT 'gli sco controllati per il superamento del corso; al momento se sono presenti più valori per corso, basta almeno uno sco per il superamento; i valori possibili corrispondono al campo id presente nella tabella mdl_scorm_scoes con scormtype = ''sco''',
  PRIMARY KEY (`id_course`,`scoid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_courses_users` (
  `id_course` int(11) NOT NULL COMMENT 'corrisponde al campo id presente nella tabella erp_courses',
  `userid` int(11) NOT NULL COMMENT 'corrisponde al campo userid presente nella tabella erp_user_update',
  `planid` int(11) NOT NULL,
  `enroldate` timestamp NOT NULL,
  `completiondate` timestamp NULL DEFAULT NULL,
  `passed` varchar(2) DEFAULT 'NO',
  `raw_time` varchar(20) DEFAULT NULL,
  `unenroldate` timestamp NULL DEFAULT NULL,
  `notifydate` timestamp NULL DEFAULT NULL,
  `active` tinyint(1) DEFAULT 1,
  `manual_enrolment` tinyint(1) DEFAULT NULL,
  `provincia` varchar(5) DEFAULT '',
  `regione` varchar(5) DEFAULT '',
  PRIMARY KEY (`id_course`,`userid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_file_log` (
  `filedate` timestamp NOT NULL,
  `filename` varchar(150) DEFAULT NULL,
  `result` varchar(10) DEFAULT NULL,
  `fileinfo` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`filedate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_parameters` (
  `name` varchar(20) NOT NULL,
  `value` varchar(100) DEFAULT NULL,
  `description` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_suspended_user` (
  `idres` int(11) NOT NULL,
  `cf` varchar(100) NOT NULL,
  `suspensiondate` timestamp NOT NULL DEFAULT current_timestamp(),
  `currentexecution` tinyint(1) DEFAULT 1,
  `exists` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`idres`,`cf`,`suspensiondate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_user_update` (
  `idres` int(11) NOT NULL,
  `idlogin` bigint(20) NOT NULL,
  `username` varchar(100) NOT NULL,
  `userid` bigint(20) NOT NULL COMMENT 'corrisponde all''id presente nella tabella mdl_user',
  `createdate` timestamp NOT NULL,
  `updatedate` timestamp NULL DEFAULT NULL,
  `result` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`userid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `erp_validity_courses` (
  `id_course` int(11) NOT NULL COMMENT 'corrisponde al campo id presente nella tabella erp_courses',
  `field_to_check` varchar(20) NOT NULL DEFAULT '',
  `value` varchar(20) NOT NULL DEFAULT '',
  `validity_days` smallint(6) DEFAULT NULL,
  PRIMARY KEY (`id_course`,`field_to_check`,`value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `inr_archived_scoes_track` (
  `id` bigint(20) NOT NULL,
  `ref_archived_id` bigint(20) NOT NULL,
  `userid` bigint(20) NOT NULL DEFAULT 0,
  `scormid` bigint(20) NOT NULL DEFAULT 0,
  `scoid` bigint(20) NOT NULL DEFAULT 0,
  `attempt` bigint(20) NOT NULL DEFAULT 1,
  `element` varchar(255) NOT NULL DEFAULT '',
  `value` longtext NOT NULL,
  `timemodified` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='bk of mdl_scorm_scoes_track';

CREATE TABLE `inr_archived_session_time_track` (
  `id` bigint(20) NOT NULL,
  `ref_archived_id` bigint(20) NOT NULL,
  `userid` bigint(20) NOT NULL DEFAULT 0,
  `scormid` bigint(20) NOT NULL DEFAULT 0,
  `scoid` bigint(20) NOT NULL DEFAULT 0,
  `attempt` bigint(20) NOT NULL DEFAULT 1,
  `sessiontime` smallint(6) NOT NULL,
  `timestart` bigint(20) NOT NULL DEFAULT 0,
  `timelastsessiontime` bigint(20) NOT NULL DEFAULT 0,
  `eventissue` char(1) DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='bk of inr_session_time_track';

CREATE TABLE `inr_message_homepage_track` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `userid` bigint(20) NOT NULL,
  `messagecode` varchar(10) NOT NULL,
  `date` datetime NOT NULL,
  `active` bit(1) NOT NULL DEFAULT b'1',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

CREATE TABLE `inr_session_time_track` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `userid` bigint(20) NOT NULL DEFAULT 0,
  `scormid` bigint(20) NOT NULL DEFAULT 0,
  `scoid` bigint(20) NOT NULL DEFAULT 0,
  `attempt` bigint(20) NOT NULL DEFAULT 1,
  `sessiontime` smallint(6) NOT NULL,
  `timestart` bigint(20) NOT NULL DEFAULT 0,
  `timelastsessiontime` bigint(20) NOT NULL DEFAULT 0,
  `eventissue` char(1) DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

/* !!!! It is no longer in use in Moodle, but I have brought it back for managing data flows to Inaz and for reporting purposes. */ 
CREATE TABLE `mdl_scorm_scoes_track` (
  `userid` bigint(20) NOT NULL DEFAULT 0,
  `scormid` bigint(20) NOT NULL DEFAULT 0,
  `scoid` bigint(20) NOT NULL DEFAULT 0,
  `attempt` bigint(20) NOT NULL DEFAULT 1,
  `element` varchar(255) NOT NULL DEFAULT '',
  `value` longtext NOT NULL,
  `timemodified` bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY (`userid`,`scormid`,`scoid`,`attempt`,`element`),
  KEY `mdl_scorscoetrac_use_ix` (`userid`),
  KEY `mdl_scorscoetrac_sco_ix` (`scormid`),
  KEY `mdl_scorscoetrac_sco2_ix` (`scoid`),
  KEY `mdl_scorscoetrac_el2_ix` (`element`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=COMPRESSED COMMENT='to track SCOes';

/*  This table was created for the management of the phishing course.  */
CREATE TABLE `mdl_test_pishing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `sessionid` smallint(6) NOT NULL,
  `coursecompletiondate` date DEFAULT NULL,
  `token` varchar(100) DEFAULT NULL,
  `senddate` datetime DEFAULT NULL,
  `senderrors` varchar(1000) DEFAULT NULL,
  `clicklinkdate` datetime DEFAULT NULL,
  `clickusernamedate` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;
