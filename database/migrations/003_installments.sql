-- Compras parceladas: cada parcela é um lançamento; as do mesmo grupo foram criadas juntas.
ALTER TABLE transactions ADD COLUMN installment_group  TEXT;    -- identificador comum das parcelas
ALTER TABLE transactions ADD COLUMN installment_number INTEGER; -- 1, 2, 3...
ALTER TABLE transactions ADD COLUMN installment_total  INTEGER; -- quantidade de parcelas
CREATE INDEX idx_transactions_installment ON transactions (installment_group, installment_number);
