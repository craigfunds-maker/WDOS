-- v109.63: the seat tracker. The official place tree of each country (states, districts and the number of wards in each) is worked out
-- from the place lists in assets/geo once per release and kept here, so the tracker opens quickly. Nothing else is stored: filled and
-- vacant seats are always worked out from the seats.
-- Rollback: DROP TABLE seat_tree_cache. Nothing else reads it.
CREATE TABLE IF NOT EXISTS seat_tree_cache (
  cc CHAR(2) NOT NULL,
  build VARCHAR(16) NOT NULL,
  tree MEDIUMTEXT NOT NULL,
  made_at DATETIME NOT NULL,
  PRIMARY KEY (cc, build)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
