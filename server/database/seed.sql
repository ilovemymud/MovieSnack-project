-- MovieSnack Initial Seed Data (idempotent)
SET client_encoding = 'UTF8';

-- Demo accounts:
--   admin@mail.ru / admin123
--   user@mail.ru  / user123
INSERT INTO users (email, password_hash, role) VALUES
    ('admin@mail.ru', '$2y$10$H6EheRYFV4BpoJVxElOSr.OGBPAprwqV003AK4JYeHiOcwTTcnSzy', 'admin'),
    ('user@mail.ru',  '$2y$10$ZYA07pRcQ4dztbFW/8fLwub3PVTEwa3LTzviKbeabEAEnBckieQBK',  'user')
ON CONFLICT DO NOTHING;

-- Genres
INSERT INTO genres (name) VALUES
    ('Мультфильмы'),
    ('Хоррор'),
    ('Комедия'),
    ('Драма'),
    ('Фантастика'),
    ('Боевик')
ON CONFLICT (name) DO NOTHING;

-- Foods
INSERT INTO foods (name) VALUES
    ('Мармеладные мишки'),
    ('Попкорн с карамелью'),
    ('Фруктовое ассорти'),
    ('Стейк с кровью'),
    ('Острые крылышки'),
    ('Томатный суп'),
    ('Начос с сыром'),
    ('Попкорн'),
    ('Пицца на компанию'),
    ('Горький шоколад'),
    ('Сыр и виноград'),
    ('Чай с печеньем'),
    ('Лапша быстрого приготовления'),
    ('Космические леденцы'),
    ('Роллы'),
    ('Бургер'),
    ('Острые чипсы'),
    ('Хот-доги')
ON CONFLICT (name) DO NOTHING;

-- Genre <-> Food pairs (resolved by name so IDs never drift)
INSERT INTO genre_food_pairs (genre_id, food_id)
SELECT g.id, f.id
FROM (VALUES
    ('Мультфильмы', 'Мармеладные мишки'),
    ('Мультфильмы', 'Попкорн с карамелью'),
    ('Мультфильмы', 'Фруктовое ассорти'),
    ('Хоррор',      'Стейк с кровью'),
    ('Хоррор',      'Острые крылышки'),
    ('Хоррор',      'Томатный суп'),
    ('Комедия',     'Начос с сыром'),
    ('Комедия',     'Попкорн'),
    ('Комедия',     'Пицца на компанию'),
    ('Драма',       'Горький шоколад'),
    ('Драма',       'Сыр и виноград'),
    ('Драма',       'Чай с печеньем'),
    ('Фантастика',  'Лапша быстрого приготовления'),
    ('Фантастика',  'Космические леденцы'),
    ('Фантастика',  'Роллы'),
    ('Боевик',      'Бургер'),
    ('Боевик',      'Острые чипсы'),
    ('Боевик',      'Хот-доги')
) AS v(genre_name, food_name)
JOIN genres g ON g.name = v.genre_name
JOIN foods  f ON f.name = v.food_name
ON CONFLICT (genre_id, food_id) DO NOTHING;

-- Movies
INSERT INTO movies (title, year, genre_id)
SELECT v.title, v.year, g.id
FROM (VALUES
    ('Шрек', 2001, 'Мультфильмы'),
    ('Рататуй', 2007, 'Мультфильмы'),
    ('Тайна Коко', 2017, 'Мультфильмы'),
    ('Оно', 2017, 'Хоррор'),
    ('Заклятие', 2013, 'Хоррор'),
    ('Сияние', 1980, 'Хоррор'),
    ('Один дома', 1990, 'Комедия'),
    ('Маска', 1994, 'Комедия'),
    ('Побег из Шоушенка', 1994, 'Драма'),
    ('Зелёная миля', 1999, 'Драма'),
    ('Интерстеллар', 2014, 'Фантастика'),
    ('Матрица', 1999, 'Фантастика'),
    ('Джон Уик', 2014, 'Боевик'),
    ('Безумный Макс: Дорога ярости', 2015, 'Боевик')
) AS v(title, year, genre_name)
JOIN genres g ON g.name = v.genre_name
ON CONFLICT (title, year) DO NOTHING;
