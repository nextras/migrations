-- fails after the CREATE TABLE
CREATE TABLE t2 (id int NOT NULL);
INSERT INTO missing_table (id) VALUES (1);
