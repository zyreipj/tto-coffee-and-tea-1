-- Back up the database first. Run the undo files newest first; the earlier code works at every step.
-- Before undoing the code too: finish or cancel open orders that use a full card's reward. The earlier code
-- would not give the card back.
-- Everything is removed only when nobody ever joined a campaign. Otherwise it stays, unused by the earlier
-- code. Codes for a full card end, because the earlier code would ask points for them.
DELETE FROM reward_codes WHERE sticker_reward_id IS NOT NULL;

SET @nothing = (SELECT COUNT(*) = 0 FROM campaign_enrollments);

SET @undo = IF(@nothing, 'ALTER TABLE reward_redemptions DROP FOREIGN KEY IF EXISTS reward_redemptions_card_fk, DROP KEY IF EXISTS reward_redemptions_live_card_unique, DROP COLUMN IF EXISTS live_sticker_reward_id', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE reward_redemptions DROP COLUMN IF EXISTS sticker_reward_id', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE reward_codes DROP FOREIGN KEY IF EXISTS reward_codes_card_fk, DROP COLUMN IF EXISTS sticker_reward_id', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'ALTER TABLE orders DROP COLUMN IF EXISTS campaign_ids', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

SET @undo = IF(@nothing, 'DROP TABLE IF EXISTS sticker_rewards, sticker_transactions, campaign_enrollments, sticker_campaigns', 'DO 0');

PREPARE undo_step FROM @undo;

EXECUTE undo_step;

DEALLOCATE PREPARE undo_step;

DELETE FROM schema_migrations WHERE version = '0026_create_sticker_campaigns.sql';
