-- AP17b: Optionale Gruppe Qualität und Recht (Artikel-Eigenschaftsgruppe + Merkmale)
-- Codes stabil. Gruppe default inaktiv (kein dg_instance_property_groups-Eintrag).
-- Kein Artikelwert. Merkmale nur Text oder Ja/Nein. Kein Datei-Upload.
SET NAMES utf8mb4;

INSERT INTO dg_article_property_groups (code, label, description, sort_order, is_system)
VALUES
    (
        'qualitaet',
        'Qualität und Recht',
        'Hinweise zu CE, Norm, Warnung und Sicherheitsdatenblatt. Angaben als Text oder Ja/Nein, ohne Datei.',
        60,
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
    SELECT 'ce_hinweis' AS code, 'CE-Hinweis' AS label,
           'Hinweis, dass eine CE-Kennzeichnung vorliegt. Keine rechtliche Prüfung.' AS description,
           'boolean' AS data_type, '' AS unit, 1 AS is_filterable, 0 AS is_searchable, 10 AS sort_order
    UNION ALL
    SELECT 'norm', 'Norm', 'Angewandte Norm oder Richtlinie als Text', 'text', '', 1, 1, 20
    UNION ALL
    SELECT 'warnhinweis', 'Warnhinweis', 'Kurzer Warnhinweis zum Artikel', 'text', '', 0, 1, 30
    UNION ALL
    SELECT 'sicherheitsdatenblatt', 'Sicherheitsdatenblatt',
           'Sicherheitsdatenblatt liegt vor. Hinweis als Ja/Nein, kein Datei-Upload.',
           'boolean', '', 1, 0, 40
) AS v
WHERE g.code = 'qualitaet'
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    data_type = VALUES(data_type),
    unit = VALUES(unit),
    is_filterable = VALUES(is_filterable),
    is_searchable = VALUES(is_searchable),
    sort_order = VALUES(sort_order);
