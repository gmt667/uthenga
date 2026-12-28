-- The contact form is open to people without an account. The old column could
-- not hold their messages, so they were lost while the page said "sent".
ALTER TABLE support_tickets MODIFY customer_id VARCHAR(30) NULL;
