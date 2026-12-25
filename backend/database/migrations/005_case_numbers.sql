-- sort_order is also the number players search for (001, 002, ...). Single
-- player and 1v1 count separately, and no number is used twice.

UPDATE cases c
JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY mode ORDER BY sort_order, id) AS position FROM cases) n ON n.id = c.id
SET c.sort_order = n.position;

CREATE UNIQUE INDEX IF NOT EXISTS cases_number ON cases (mode, sort_order);
