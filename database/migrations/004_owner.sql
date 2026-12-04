-- "De quem é" o lançamento: a coluna user_id passa a ser a pessoa dona do lançamento
-- (Lobim ou Fabíola), que pode ser escolhida no formulário. Quem registrou fica em created_by.
ALTER TABLE transactions ADD COLUMN created_by INTEGER REFERENCES users(id);
UPDATE transactions SET created_by = user_id WHERE source <> 'recorrente';
