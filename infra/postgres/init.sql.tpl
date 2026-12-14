-- One database and one least-privilege role per service ("database per service").
-- A compromised gateway cannot read candidates; the core API cannot read password hashes.
CREATE ROLE gateway LOGIN PASSWORD :'gateway_password';
CREATE ROLE core LOGIN PASSWORD :'core_password';
CREATE DATABASE gateway OWNER gateway;
CREATE DATABASE core OWNER core;
REVOKE ALL ON DATABASE gateway FROM PUBLIC;
REVOKE ALL ON DATABASE core FROM PUBLIC;
