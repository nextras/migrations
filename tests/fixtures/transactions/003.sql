-- fails on the duplicate key after the CREATE TABLE, which MySQL commits implicitly
CREATE TABLE t2 (id int NOT NULL);
INSERT INTO t1 (id) VALUES (1);
