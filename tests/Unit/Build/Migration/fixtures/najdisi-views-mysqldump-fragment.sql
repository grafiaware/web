-- Fragment baseline najdisi.sql: mysqldump stub + finální VIEW (bez dat tabulek).

DROP TABLE IF EXISTS `fulltree`;
/*!50001 DROP VIEW IF EXISTS `fulltree`*/;
/*!50001 CREATE VIEW `fulltree` AS SELECT
 1 AS `uidqq`,
  1 AS `depth`,
  1 AS `left_node`,
  1 AS `right_node`,
  1 AS `parent_uid` */;

DROP TABLE IF EXISTS `hierarchy_view`;
/*!50001 DROP VIEW IF EXISTS `hierarchy_view`*/;
/*!50001 CREATE VIEW `hierarchy_view` AS SELECT
 1 AS `uid`,
  1 AS `left_node`,
  1 AS `right_node`,
  1 AS `parent_uid`,
  1 AS `lang_code`,
  1 AS `uid_fk`,
  1 AS `id`,
  1 AS `api_module_fk`,
  1 AS `api_generator_fk`,
  1 AS `list`,
  1 AS `order`,
  1 AS `title`,
  1 AS `active`,
  1 AS `auto_generated` */;

/*!50001 DROP VIEW IF EXISTS `fulltree`*/;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `fulltree` AS select `node`.`uid` AS `uidqq`,count(`parent`.`uid`) - 1 AS `depth`,`node`.`left_node` AS `left_node`,`node`.`right_node` AS `right_node`,`node`.`parent_uid` AS `parent_uid` from (`hierarchy` `node` join `hierarchy` `parent` on(`node`.`left_node` between `parent`.`left_node` and `parent`.`right_node`)) group by `node`.`uid` */;

/*!50001 DROP VIEW IF EXISTS `hierarchy_view`*/;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `hierarchy_view` AS select `hierarchy`.`uid` AS `uid`,`hierarchy`.`left_node` AS `left_node`,`hierarchy`.`right_node` AS `right_node`,`hierarchy`.`parent_uid` AS `parent_uid`,`menu_item`.`lang_code_fk` AS `lang_code`,`menu_item`.`uid_fk` AS `uid_fk`,`menu_item`.`id` AS `id`,`menu_item`.`api_module_fk` AS `api_module_fk`,`menu_item`.`api_generator_fk` AS `api_generator_fk`,`menu_item`.`list` AS `list`,`menu_item`.`order` AS `order`,`menu_item`.`title` AS `title`,`menu_item`.`active` AS `active`,`menu_item`.`auto_generated` AS `auto_generated` from (`hierarchy` left join `menu_item` on(`hierarchy`.`uid` = `menu_item`.`uid_fk`)) */;
