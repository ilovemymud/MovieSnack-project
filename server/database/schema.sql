-- MovieSnack PostgreSQL Schema (idempotent)

CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(16) NOT NULL DEFAULT 'user' CHECK (role IN ('user', 'admin')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email_lower
    ON users (LOWER(email));

CREATE TABLE IF NOT EXISTS genres (
    id SERIAL PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS foods (
    id SERIAL PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS genre_food_pairs (
    id SERIAL PRIMARY KEY,
    genre_id INTEGER NOT NULL REFERENCES genres(id) ON DELETE CASCADE,
    food_id INTEGER NOT NULL REFERENCES foods(id) ON DELETE CASCADE,
    UNIQUE (genre_id, food_id)
);

CREATE INDEX IF NOT EXISTS idx_genre_food_pairs_genre_id
    ON genre_food_pairs (genre_id);

CREATE INDEX IF NOT EXISTS idx_genre_food_pairs_food_id
    ON genre_food_pairs (food_id);

CREATE TABLE IF NOT EXISTS movies (
    id SERIAL PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    year SMALLINT NOT NULL CHECK (year >= 1888 AND year <= 2100),
    genre_id INTEGER NOT NULL REFERENCES genres(id) ON DELETE CASCADE,
    UNIQUE (title, year)
);

CREATE INDEX IF NOT EXISTS idx_movies_genre_id
    ON movies (genre_id);

CREATE TABLE IF NOT EXISTS favorites (
    id SERIAL PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    food_id INTEGER NOT NULL REFERENCES foods(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, food_id)
);

CREATE INDEX IF NOT EXISTS idx_favorites_user_id
    ON favorites (user_id);

CREATE TABLE IF NOT EXISTS pick_history (
    id SERIAL PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    genre_id INTEGER REFERENCES genres(id) ON DELETE SET NULL,
    food_id INTEGER REFERENCES foods(id) ON DELETE SET NULL,
    genre_name VARCHAR(60) NOT NULL,
    food_name VARCHAR(120) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_pick_history_user_created
    ON pick_history (user_id, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_pick_history_food_id
    ON pick_history (food_id);

CREATE TABLE IF NOT EXISTS ratings (
    id SERIAL PRIMARY KEY,
    history_id INTEGER NOT NULL UNIQUE REFERENCES pick_history(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    value SMALLINT NOT NULL CHECK (value BETWEEN 1 AND 5),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
