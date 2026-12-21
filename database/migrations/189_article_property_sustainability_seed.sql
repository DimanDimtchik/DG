-- AP17c: Optionale Gruppe Nachhaltigkeit (Artikel-Eigenschaftsgruppe + Merkmale)
-- Codes stabil. Gruppe default inaktiv (kein dg_instance_property_groups-Eintrag).
-- Kein Artikelwert.
SET NAMES utf8mb4;

INSERT INTO dg_article_property_groups (code, label, description, sort_order, is_system)
VALUES
    (
        'nachhaltigkeit',
        'Nachhaltigkeit',
        'Angaben zu Recyclinganteil, Herkunft der Rohstoffe und Entsorgung. Nur Stammdaten, keine Buchung.',
        70,
        1
    )
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_system = VALUES(is_system);

INSERT INTO dg_article_properties
    (group_id, code, label, description, data_type, unit, is_required, is_filterable, is_searchable, sort_order)
SELECT g.id, v.code, v.label, v.description, v.data_type, v.unit, 0, v.is_filterable, v.is_searchable, v.sort_order
FROM dg_article_property_groups g
INNER JOIN (
    SELECT 'recyclinganteil' AS code, 'Recyclinganteil' AS label,
           'Anteil recycelten Materials am Artikel' AS description,
           'decimal' AS data_type, '%' AS unit, 1 AS is_filterable, 0 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'rohstoff_herkunft', 'Herkunft der Rohstoffe',
           'Herkunft der verwendeten Rohstoffe als Text',
           'text', '', 1, 1, 20
    UNION ALL
    SELECT 'entsorgungshinweis', 'Entsorgungshinweis',
           'Hinweis zur Entsorgung des Artikels',
           'text', '', 0, 1, 30
) AS v
WHERE g.code = 'nachhaltigkeit'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);
