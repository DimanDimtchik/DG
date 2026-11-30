-- AP4: Optionale Branchenpakete (Artikel-Eigenschaftsgruppen + Merkmale)
-- Codes stabil. Gruppen default inaktiv (kein dg_instance_property_groups-Eintrag).
-- Kein Zwang zur Aktivierung; Instanz schaltet nur benötigte Pakete ein.
SET NAMES utf8mb4;

INSERT INTO dg_article_property_groups (code, label, description, sort_order, is_system)
VALUES
    (
        'gastronomie',
        'Gastronomie',
        'Speisen/Getränke: Allergene, Kühlung, Haltbarkeit. Nur aktivieren, wenn Gastronomie-Artikel geführt werden.',
        100,
        1
    ),
    (
        'kfz',
        'KFZ / Fahrzeuge',
        'Fahrzeuge und KFZ-Teile: Kennzeichen, FIN, Kraftstoff. Geeignet auch für Firmenwagen als Stammdaten (Anlage-Rolle später).',
        110,
        1
    ),
    (
        'pharma',
        'Pharma / Gesundheit',
        'Arzneimittel-/Gesundheitsartikel: PZN, Wirkstoff, Rezeptpflicht. Keine Abgabe-/Rezeptbuchung — nur Stammdaten.',
        120,
        1
    ),
    (
        'elektronik',
        'Elektronik',
        'Geräte und Bauteile: Spannung, Leistung, Schutzart, Energieeffizienz.',
        130,
        1
    ),
    (
        'textil',
        'Textil',
        'Bekleidung und Stoffe: Größe, Zusammensetzung, Pflegehinweis.',
        140,
        1
    )
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_system = VALUES(is_system);

-- gastronomie
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, allowed_values_json, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, v.allowed_values_json, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'allergene' AS code, 'Allergene' AS label,
           'Allergenhinweis nach LMIV (Freitext oder Kurzcodes)' AS description,
           'text' AS data_type, '' AS unit, NULL AS allowed_values_json,
           1 AS is_filterable, 1 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'kuehlpflicht', 'Kühlpflicht', 'Artikel muss gekühlt gelagert/verkauft werden', 'boolean', '', NULL, 1, 0, 20
    UNION ALL
    SELECT 'haltbarkeit_tage', 'Haltbarkeit', 'Typische Haltbarkeit ab Herstellung/Öffnung', 'integer', 'Tage', NULL, 1, 0, 30
    UNION ALL
    SELECT 'alkohol_vol', 'Alkoholgehalt', 'Volumenprozent Alkohol (Getränke)', 'decimal', '% vol', NULL, 1, 0, 40
) AS v
WHERE g.code = 'gastronomie'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    allowed_values_json = VALUES(allowed_values_json),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- kfz
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, allowed_values_json, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, v.allowed_values_json, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'kennzeichen' AS code, 'Kennzeichen' AS label,
           'Amtliches Kennzeichen (Fahrzeugstamm)' AS description,
           'text' AS data_type, '' AS unit, NULL AS allowed_values_json,
           1 AS is_filterable, 1 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'fin_vin', 'FIN / VIN', 'Fahrzeug-Identifizierungsnummer', 'text', '', NULL, 1, 1, 20
    UNION ALL
    SELECT 'kraftstoff', 'Kraftstoff', 'Antriebsart', 'select', '',
           '["Benzin","Diesel","Elektro","Hybrid","Gas","Sonstiges"]', 1, 0, 30
    UNION ALL
    SELECT 'hubraum_ccm', 'Hubraum', 'Hubraum in Kubikzentimetern', 'integer', 'cm³', NULL, 1, 0, 40
) AS v
WHERE g.code = 'kfz'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    allowed_values_json = VALUES(allowed_values_json),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- pharma
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, allowed_values_json, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, v.allowed_values_json, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'pzn' AS code, 'PZN' AS label,
           'Pharmazentralnummer (Stammdaten, keine Abgabeprüfung)' AS description,
           'text' AS data_type, '' AS unit, NULL AS allowed_values_json,
           1 AS is_filterable, 1 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'wirkstoff', 'Wirkstoff', 'Wirkstoffbezeichnung', 'text', '', NULL, 1, 1, 20
    UNION ALL
    SELECT 'rezeptpflichtig', 'Rezeptpflichtig', 'Kennzeichnung Rezeptpflicht (Hinweis, keine Rezeptbuchung)', 'boolean', '', NULL, 1, 0, 30
    UNION ALL
    SELECT 'darreichungsform', 'Darreichungsform', 'Form der Zubereitung', 'select', '',
           '["Tablette","Kapsel","Lösung","Creme","Salbe","Spray","Sonstiges"]', 1, 0, 40
) AS v
WHERE g.code = 'pharma'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    allowed_values_json = VALUES(allowed_values_json),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- elektronik
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, allowed_values_json, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, v.allowed_values_json, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'spannung_v' AS code, 'Spannung' AS label,
           'Nennspannung' AS description,
           'decimal' AS data_type, 'V' AS unit, NULL AS allowed_values_json,
           1 AS is_filterable, 0 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'leistung_w', 'Leistung', 'Nennleistung', 'decimal', 'W', NULL, 1, 0, 20
    UNION ALL
    SELECT 'schutzart_ip', 'Schutzart IP', 'IP-Kennzeichnung (z. B. IP65)', 'text', '', NULL, 1, 1, 30
    UNION ALL
    SELECT 'energieeffizienz', 'Energieeffizienz', 'Effizienzklasse laut Kennzeichnung', 'select', '',
           '["A","B","C","D","E","F","G"]', 1, 0, 40
) AS v
WHERE g.code = 'elektronik'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    allowed_values_json = VALUES(allowed_values_json),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- textil
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, allowed_values_json, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, v.allowed_values_json, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'groesse' AS code, 'Größe' AS label,
           'Konfektions-/Maßgröße' AS description,
           'text' AS data_type, '' AS unit, NULL AS allowed_values_json,
           1 AS is_filterable, 1 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'zusammensetzung', 'Zusammensetzung', 'Materialzusammensetzung (z. B. 80% Baumwolle)', 'text', '', NULL, 0, 1, 20
    UNION ALL
    SELECT 'pflegehinweis', 'Pflegehinweis', 'Wasch-/Pflegeangabe', 'text', '', NULL, 0, 1, 30
    UNION ALL
    SELECT 'textil_typ', 'Textiltyp', 'Art des Textils', 'select', '',
           '["Bekleidung","Heimtextil","Stoff","Schuhe","Accessoire","Sonstiges"]', 1, 0, 40
) AS v
WHERE g.code = 'textil'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    allowed_values_json = VALUES(allowed_values_json),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);
