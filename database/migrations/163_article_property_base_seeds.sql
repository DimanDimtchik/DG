-- AP3: Basis-Seeds Artikel-Eigenschaftsgruppen + Kern-Merkmale
-- Codes stabil. Gruppen default inaktiv (Aktivierung = Instanz).
-- Kernfeld track_stock bleibt führend für „lagergeführt“ — kein doppeltes Merkmal.
SET NAMES utf8mb4;

INSERT INTO dg_article_property_groups (code, label, description, sort_order, is_system)
VALUES
    (
        'allgemein',
        'Allgemein',
        'Übergreifende Stammdaten-Merkmale (Material, Farbe, Hersteller). Nummer, GTIN und Titel bleiben Kernfelder.',
        10,
        1
    ),
    (
        'masse_gewicht',
        'Maße & Gewicht',
        'Abmessungen und Gewicht für Lager/Versand. Keine parallelen Kernspalten am Artikel — Werte nur hier.',
        20,
        1
    ),
    (
        'lagerung',
        'Lagerung',
        'Hinweise zur Lagerung (Temperatur, Gefahrstoff). Bestandsführung bleibt das Kernfeld „Lagerbestand führen“ (track_stock).',
        30,
        1
    ),
    (
        'dienstleistung',
        'Dienstleistung',
        'Merkmale für Leistungen (Dauer, Vor-Ort). Katalogtyp Ware/Leistung bleibt Kernfeld.',
        40,
        1
    )
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_system = VALUES(is_system);

-- allgemein
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'material' AS code, 'Material' AS label,
           'Werkstoff oder Stoffbezeichnung' AS description,
           'text' AS data_type, '' AS unit, 1 AS is_filterable, 1 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'farbe', 'Farbe', 'Farbangabe oder RAL/Bezeichnung', 'text', '', 1, 1, 20
    UNION ALL
    SELECT 'hersteller', 'Hersteller', 'Herstellername (nicht GTIN — GTIN bleibt Kernfeld)', 'text', '', 1, 1, 30
) AS v
WHERE g.code = 'allgemein'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- masse_gewicht
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'gewicht_netto_kg' AS code, 'Nettogewicht' AS label,
           'Gewicht ohne Verpackung' AS description,
           'decimal' AS data_type, 'kg' AS unit, 1 AS is_filterable, 0 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'laenge_mm', 'Länge', 'Außenmaß Länge', 'decimal', 'mm', 1, 0, 20
    UNION ALL
    SELECT 'breite_mm', 'Breite', 'Außenmaß Breite', 'decimal', 'mm', 1, 0, 30
    UNION ALL
    SELECT 'hoehe_mm', 'Höhe', 'Außenmaß Höhe', 'decimal', 'mm', 1, 0, 40
) AS v
WHERE g.code = 'masse_gewicht'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- lagerung (kein Merkmal „lagergeführt“ — Kernfeld track_stock)
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'lagerhinweis' AS code, 'Lagerhinweis' AS label,
           'Freitext zur Lagerung (z. B. trocken, stehend)' AS description,
           'text' AS data_type, '' AS unit, 0 AS is_filterable, 1 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'temp_min_c', 'Mindesttemperatur', 'Untere Lagertemperatur', 'decimal', '°C', 1, 0, 20
    UNION ALL
    SELECT 'temp_max_c', 'Maximaltemperatur', 'Obere Lagertemperatur', 'decimal', '°C', 1, 0, 30
    UNION ALL
    SELECT 'gefahrstoff', 'Gefahrstoff', 'Kennzeichnung als Gefahrstoff (Hinweis, keine Gefahrgut-Buchung)', 'boolean', '', 1, 0, 40
) AS v
WHERE g.code = 'lagerung'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);

-- dienstleistung
INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'dauer_minuten' AS code, 'Dauer' AS label,
           'Typische Dauer der Leistung' AS description,
           'integer' AS data_type, 'min' AS unit, 1 AS is_filterable, 0 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'vor_ort', 'Vor Ort', 'Leistung findet beim Kunden statt', 'boolean', '', 1, 0, 20
) AS v
WHERE g.code = 'dienstleistung'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);
