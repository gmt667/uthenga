-- What visitors say about a place in Malawi. One each, and the office can take one down.
CREATE TABLE IF NOT EXISTS uthenga_place_reviews (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    place VARCHAR(60) NOT NULL,
    user_id VARCHAR(64) NOT NULL,
    user_name VARCHAR(120) NOT NULL,
    rating TINYINT NOT NULL,
    words VARCHAR(1500) NOT NULL,
    is_hidden TINYINT(1) NOT NULL DEFAULT 0,
    hidden_by VARCHAR(64) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY one_each (place, user_id),
    KEY newest (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
