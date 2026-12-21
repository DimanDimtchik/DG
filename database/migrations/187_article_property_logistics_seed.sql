-- AP17a: Optionale Gruppe Logistik (Artikel-Eigenschaftsgruppe + Merkmale)
-- Codes stabil. Gruppe default inaktiv (kein dg_instance_property_groups-Eintrag).
-- Kein Artikelwert. Gefahrstoff bleibt in der Gruppe Lagerung, kein zweites Feld.
SET NAMES utf8mb4;

INSERT INTO dg_article_property_groups (code, label, description, sort_order, is_system)
VALUES
    (
        'logistik',
        'Logistik',
        'Versandangaben: Versandgewicht, Sperrgut, Zerbrechlichkeit, Kühltransport. Gefahrstoff bleibt in der Gruppe Lagerung.',
        50,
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
    SELECT 'versandgewicht_kg' AS code, 'Versandgewicht' AS label,
           'Gewicht inklusive Versandverpackung' AS description,
           'decimal' AS data_type, 'kg' AS unit, 1 AS is_filterable, 0 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'sperrgut', 'Sperrgut', 'Sendung gilt als Sperrgut', 'boolean', '', 1, 0, 20
    UNION ALL
    SELECT 'zerbrechlich', 'Zerbrechlich', 'Artikel ist zerbrechlich', 'boolean', '', 1, 0, 30
    UNION ALL
    SELECT 'kuehltransport', 'Kühltransport', 'Transport muss gekühlt erfolgen', 'boolean', '', 1, 0, 40
) AS v
WHERE g.code = 'logistik'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);
