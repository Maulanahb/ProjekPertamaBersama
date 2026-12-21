use std::fs;
use std::path::Path;

use csv::ReaderBuilder;

use crate::normalize::{
    collapse_whitespace, detect_columns, extract_po_number, is_total_row, normalize_unit,
    parse_number, round_to,
};
use crate::types::{ColumnMap, ParsedItem, ParsedPo};

const EMPTY_FILE_WARNING: &str = "Berkas spreadsheet kosong atau tidak dapat dibaca.";
const NO_ITEMS_WARNING: &str = "Tidak ditemukan baris item dengan kolom nama & qty yang valid.";

pub fn parse_csv_file(path: &Path) -> Result<ParsedPo, String> {
    let bytes = fs::read(path).map_err(|err| format!("gagal membaca file CSV: {err}"))?;
    let content =
        std::str::from_utf8(&bytes).map_err(|_| "file CSV bukan UTF-8 valid".to_string())?;

    parse_csv_str(content)
}

pub fn parse_csv_str(input: &str) -> Result<ParsedPo, String> {
    let delimiter = detect_delimiter(input);
    if has_unclosed_quote(input, delimiter) {
        return Err("format CSV tidak valid: tanda kutip tidak tertutup".to_string());
    }

    let mut reader = ReaderBuilder::new()
        .has_headers(false)
        .flexible(true)
        .delimiter(delimiter)
        .from_reader(input.as_bytes());

    let mut rows: Vec<Vec<String>> = Vec::new();
    for result in reader.records() {
        let record = result.map_err(|err| format!("format CSV tidak valid: {err}"))?;
        let cleaned: Vec<String> = record
            .iter()
            .map(|cell| cell.replace('\u{FEFF}', "").trim().to_string())
            .collect();

        if cleaned.iter().any(|cell| !cell.is_empty()) {
            rows.push(cleaned);
        }
    }

    if rows.is_empty() {
        return Ok(empty_po());
    }

    let mut header_idx: Option<usize> = None;
    let mut col_map = ColumnMap::default_positional();
    let mut external_po_number: Option<String> = None;
    let mut header_lines: Vec<String> = Vec::new();

    for (idx, row) in rows.iter().enumerate() {
        let joined = row
            .iter()
            .map(|cell| cell.trim())
            .collect::<Vec<&str>>()
            .join(" ");

        if external_po_number.is_none() {
            external_po_number = extract_po_number(&joined);
        }
        header_lines.push(joined);

        let detected = detect_columns(row);
        if detected.name.is_some() && detected.qty.is_some() {
            header_idx = Some(idx);
            col_map = detected;
            break;
        }
    }

    let start_idx = match header_idx {
        Some(idx) => idx + 1,
        None => {
            header_lines.clear();
            external_po_number = None;
            0
        }
    };

    let mut items: Vec<ParsedItem> = Vec::new();
    let mut warnings: Vec<String> = Vec::new();
    for (offset, row) in rows[start_idx..].iter().enumerate() {
        let raw_name = cell_at(row, col_map.name).unwrap_or("");
        let raw_qty = cell_at(row, col_map.qty).unwrap_or("");

        if (raw_name.is_empty() && raw_qty.is_empty()) || is_total_row(raw_name) {
            continue;
        }

        let qty = if raw_qty.is_empty() {
            0.0
        } else {
            match parse_number(raw_qty) {
                Some(value) if value >= 0.0 => value,
                _ => {
                    warnings.push(format!(
                        "Baris {}: jumlah tidak valid; diatur ke 0 untuk ditinjau.",
                        offset + 1
                    ));
                    0.0
                }
            }
        };
        let raw_unit = cell_at(row, col_map.unit).unwrap_or("");
        let unit = if raw_unit.is_empty() {
            String::new()
        } else {
            normalize_unit(raw_unit)
        };
        let po_unit_price = col_map
            .price
            .and_then(|idx| row.get(idx))
            .and_then(|value| parse_number(value))
            .filter(|&price| price > 0.0)
            .map(|price| round_to(price, 2));
        let notes = cell_at(row, col_map.notes)
            .filter(|value| !value.is_empty())
            .map(str::to_string);

        items.push(ParsedItem {
            raw_name: collapse_whitespace(raw_name),
            quantity: round_to(qty, 3),
            unit,
            po_unit_price,
            notes,
        });
    }

    if items.is_empty() {
        warnings.push(NO_ITEMS_WARNING.to_string());
    }

    Ok(ParsedPo {
        external_po_number,
        header_lines,
        items,
        parser_engine: "rust_csv".to_string(),
        warnings,
    })
}

fn detect_delimiter(input: &str) -> u8 {
    let mut total_semi = 0usize;
    let mut total_comma = 0usize;

    for raw_line in input
        .lines()
        .map(|line| line.replace('\u{FEFF}', ""))
        .filter(|line| !line.trim().is_empty())
        .take(20)
    {
        let semi = raw_line.matches(';').count();
        let comma = raw_line.matches(',').count();
        total_semi += semi;
        total_comma += comma;

        let candidates = if semi > comma {
            [b';', b',']
        } else {
            [b',', b';']
        };
        for delim in candidates {
            let mut single = ReaderBuilder::new()
                .has_headers(false)
                .flexible(true)
                .delimiter(delim)
                .from_reader(raw_line.as_bytes());
            if let Some(Ok(record)) = single.records().next() {
                let cells: Vec<String> = record
                    .iter()
                    .map(|cell| cell.trim().to_string())
                    .collect();
                let detected = detect_columns(&cells);
                if detected.name.is_some() && detected.qty.is_some() {
                    return delim;
                }
            }
        }
    }

    if total_semi > total_comma {
        b';'
    } else {
        b','
    }
}

fn has_unclosed_quote(input: &str, delimiter: u8) -> bool {
    let delim_char = delimiter as char;
    let mut in_quotes = false;
    let mut at_field_start = true;
    let mut chars = input.chars().peekable();

    while let Some(c) = chars.next() {
        if c == '"' {
            if in_quotes {
                if chars.peek() == Some(&'"') {
                    chars.next();
                } else {
                    in_quotes = false;
                }
            } else if at_field_start {
                in_quotes = true;
                at_field_start = false;
            }
        } else if !in_quotes {
            if c == delim_char || c == '\n' || c == '\r' {
                at_field_start = true;
            } else if c != '\u{FEFF}' && !c.is_whitespace() {
                at_field_start = false;
            }
        }
    }

    in_quotes
}

fn cell_at(row: &[String], col: Option<usize>) -> Option<&str> {
    col.and_then(|idx| row.get(idx)).map(|s| s.as_str())
}

fn empty_po() -> ParsedPo {
    ParsedPo {
        external_po_number: None,
        header_lines: Vec::new(),
        items: Vec::new(),
        parser_engine: "rust_csv".to_string(),
        warnings: vec![EMPTY_FILE_WARNING.to_string()],
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use std::time::{SystemTime, UNIX_EPOCH};

    #[test]
    fn parses_standard_csv_matching_php_fixture() {
        let input = "No,Nama Barang,Qty,Satuan,Harga PO,Catatan\n1,Ayam Dada/Paha,15.5,KG,42500,potong sedang\n2,Sawi Hijau,4,kg,16500,\n";
        let parsed = parse_csv_str(input).expect("CSV valid harus berhasil");

        assert_eq!(parsed.parser_engine, "rust_csv");
        assert!(parsed.warnings.is_empty());
        assert_eq!(parsed.items.len(), 2);
        assert_eq!(parsed.items[0].raw_name, "Ayam Dada/Paha");
        assert_eq!(parsed.items[0].quantity, 15.5);
        assert_eq!(parsed.items[0].unit, "kg");
        assert_eq!(parsed.items[0].po_unit_price, Some(42500.0));
        assert_eq!(parsed.items[0].notes.as_deref(), Some("potong sedang"));
        assert_eq!(parsed.items[1].raw_name, "Sawi Hijau");
        assert_eq!(parsed.items[1].quantity, 4.0);
        assert_eq!(parsed.items[1].notes, None);
    }

    #[test]
    fn handles_semicolon_bom_crlf_and_quoted_fields() {
        let input = "\u{FEFF}No;Nama Barang;Qty;Satuan;Harga PO;Catatan\r\n1;\"Ayam Dada, fillet\";15,5;KG;\"Rp 42.500\";\"potong; sedang\"\r\n\r\n;Sub Total;15,5;;;42500;\r\n";
        let parsed = parse_csv_str(input).expect("CSV titik koma harus berhasil");

        assert!(parsed.warnings.is_empty());
        assert_eq!(parsed.items.len(), 1);
        assert_eq!(parsed.items[0].raw_name, "Ayam Dada, fillet");
        assert_eq!(parsed.items[0].quantity, 15.5);
        assert_eq!(parsed.items[0].unit, "kg");
        assert_eq!(parsed.items[0].po_unit_price, Some(42500.0));
        assert_eq!(parsed.items[0].notes.as_deref(), Some("potong; sedang"));
    }

    #[test]
    fn falls_back_to_positional_columns_when_header_missing() {
        let parsed = parse_csv_str("Ayam Dada,2,kg,40000,segar\n").expect("CSV tanpa header valid");

        assert_eq!(parsed.items.len(), 1);
        assert_eq!(parsed.items[0].raw_name, "Ayam Dada");
        assert_eq!(parsed.items[0].quantity, 2.0);
        assert_eq!(parsed.items[0].unit, "kg");
        assert_eq!(parsed.items[0].po_unit_price, Some(40000.0));
        assert_eq!(parsed.items[0].notes.as_deref(), Some("segar"));
    }

    #[test]
    fn collects_header_lines_and_po_number_before_table() {
        let input = "PO/RS/001\nTanggal PO: 19/12/2026\nKirim: 2026-12-20\nRS Kepanjen\nNama Barang,Qty,Satuan\nTelur,5,kg\n";
        let parsed = parse_csv_str(input).expect("CSV dengan metadata harus berhasil");

        assert_eq!(parsed.external_po_number.as_deref(), Some("PO/RS/001"));
        assert!(parsed.header_lines.iter().any(|l| l.contains("19/12/2026")));
        assert!(parsed.header_lines.iter().any(|l| l.contains("RS Kepanjen")));
        assert_eq!(parsed.items.len(), 1);
    }

    #[test]
    fn empty_or_header_only_csv_returns_warning() {
        let empty = parse_csv_str("").expect("CSV kosong harus mengembalikan warning");
        assert_eq!(empty.warnings, vec![EMPTY_FILE_WARNING]);

        let header_only =
            parse_csv_str("Nama Barang,Qty,Satuan\n").expect("header-only harus valid");
        assert_eq!(header_only.warnings, vec![NO_ITEMS_WARNING]);
    }

    #[test]
    fn rejects_invalid_utf8_file_without_panicking() {
        let nanos = SystemTime::now()
            .duration_since(UNIX_EPOCH)
            .expect("waktu sistem valid")
            .as_nanos();
        let temp_path = std::env::temp_dir().join(format!("rust_po_invalid_{nanos}.csv"));
        fs::write(&temp_path, [0xFF_u8, 0xFE_u8]).expect("tulis temp file");

        let result = parse_csv_file(&temp_path);
        let _ = fs::remove_file(&temp_path);

        assert!(result.is_err());
    }

    #[test]
    fn detects_semicolon_table_after_comma_metadata() {
        let input = "RS Malang, 20 Des 2026\nNama Barang;Qty;Satuan\nTelur;5;kg\n";
        let parsed = parse_csv_str(input).expect("metadata berkoma + tabel titik koma valid");

        assert!(parsed.warnings.is_empty());
        assert_eq!(parsed.items.len(), 1);
        assert_eq!(parsed.items[0].raw_name, "Telur");
        assert_eq!(parsed.items[0].quantity, 5.0);
        assert_eq!(parsed.items[0].unit, "kg");
    }

    #[test]
    fn clamps_negative_and_non_numeric_qty_with_warning() {
        let input = "Nama Barang,Qty,Satuan\nAyam,-2,kg\nTelur,abc,kg\n";
        let parsed = parse_csv_str(input).expect("baris qty tidak valid tetap dikembalikan untuk ditinjau");

        assert_eq!(parsed.items.len(), 2);
        assert_eq!(parsed.items[0].quantity, 0.0);
        assert_eq!(parsed.items[1].quantity, 0.0);
        assert_eq!(
            parsed.warnings,
            vec![
                "Baris 1: jumlah tidak valid; diatur ke 0 untuk ditinjau.",
                "Baris 2: jumlah tidak valid; diatur ke 0 untuk ditinjau.",
            ]
        );
    }

    #[test]
    fn headerless_csv_does_not_leak_item_rows_into_header_lines() {
        let input = "Beras RS 2026-12-20,2,kg,15000,PO-ABC-1 Kirim 2026-12-22\n";
        let parsed = parse_csv_str(input).expect("CSV tanpa header valid");

        assert!(parsed.header_lines.is_empty());
        assert_eq!(parsed.external_po_number, None);
        assert_eq!(parsed.items.len(), 1);
    }

    #[test]
    fn rejects_unclosed_quote_csv() {
        let result = parse_csv_str("Nama Barang,Qty,Satuan\n\"Ayam Dada,1,kg\n");

        assert!(result.is_err());
    }
}
