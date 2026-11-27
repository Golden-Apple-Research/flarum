#!/usr/bin/bash

KEY=$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c40)



sqlite3 storage/flarum.sqlite \
  "INSERT INTO api_keys (key, user_id, created_at) VALUES ('$KEY', 1, datetime('now'));"
