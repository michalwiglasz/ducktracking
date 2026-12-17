ALTER TABLE import_messages
    MODIFY outcome ENUM('created','updated','duplicate','sender_denied','too_large','needs_review','ignored') NOT NULL;
