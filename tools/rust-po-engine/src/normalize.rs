use crate::types::ColumnMap;

pub fn normalize_unit(unit: &str) -> String {
    let clean: String = unit
        .replace('\u{00A0}', "")
        .chars()
        .filter(|c| !c.is_whitespace())
        .flat_map(char::to_lowercase)
        .collect();

    if clean.is_empty() {
        return String::new();
    }

    let mapped = match clean.as_str() {
        "kg" | "kilo" | "kilogram" => "kg",
        "gr" | "g" | "gram" => "gram",
        "pack" | "pak" | "px" | "pck" => "pack",
        "btl" | "botol" => "btl",
        "pcs" | "pc" => "pcs",
        "ikat" | "ikt" => "ikat",
        "bks" | "bungkus" => "bks",
        "ltr" | "liter" | "l" => "liter",
        "sisir" => "sisir",
        "dus" | "karton" => "dus",
        "box" => "box",
        "slop" => "slop",
        "klg" | "kaleng" => "kaleng",
        "bh" | "buah" | "bj" => "buah",
        "galon" => "galon",
        "sak" => "sak",
        "rtg" | "renteng" => "renteng",
        "roll" | "rol" => "roll",
        "ktk" | "kotak" => "kotak",
        "btr" | "butir" => "butir",
        other => other,
    };

    mapped.to_string()
}

pub fn parse_number(raw: &str) -> Option<f64> {
    let stripped = raw
        .replace("Rp", "")
        .replace("rp", "")
        .replace("IDR", "")
        .replace(' ', "");
    let clean = stripped.trim();

    if clean.is_empty() {
        return None;
    }

    let normalized = if is_indonesian_thousands(clean) {
        clean.replace('.', "")
    } else if clean.contains(',') && !clean.contains('.') {
        clean.replace(',', ".")
    } else if clean.contains(',') && clean.contains('.') {
        clean.replace('.', "").replace(',', ".")
    } else {
        clean.to_string()
    };

    normalized.parse::<f64>().ok().filter(|v| v.is_finite())
}

fn is_indonesian_thousands(value: &str) -> bool {
    let mut parts = value.split('.');
    let first = match parts.next() {
        Some(part) if !part.is_empty() && part.len() <= 3 && part.bytes().all(|b| b.is_ascii_digit()) => part,
        _ => return false,
    };
    let _ = first;

    let rest: Vec<&str> = parts.collect();
    !rest.is_empty() && rest.iter().all(|part| part.len() == 3 && part.bytes().all(|b| b.is_ascii_digit()))
}

pub fn collapse_whitespace(raw: &str) -> String {
    raw.replace('\u{00A0}', " ")
        .split_whitespace()
        .collect::<Vec<&str>>()
        .join(" ")
}

pub fn extract_po_number(line: &str) -> Option<String> {
    let bytes = line.as_bytes();
    let len = bytes.len();
    let mut i = 0;

    while i + 3 <= len {
        let prev_is_word = i > 0 && is_ascii_word(bytes[i - 1]);
        if !prev_is_word
            && (bytes[i] == b'P' || bytes[i] == b'p')
            && (bytes[i + 1] == b'O' || bytes[i + 1] == b'o')
            && (bytes[i + 2] == b'/' || bytes[i + 2] == b'-')
        {
            let start = i;
            let mut end = i + 3;
            while end < len && is_po_char(bytes[end]) {
                end += 1;
            }
            while end > start + 3 && (bytes[end - 1] == b'/' || bytes[end - 1] == b'-') {
                end -= 1;
            }
            let trailing_is_word = end < len && is_ascii_word(bytes[end]);
            if end > start + 3 && !trailing_is_word {
                return Some(line[start..end].to_ascii_uppercase());
            }
            i = end;
            continue;
        }
        i += 1;
    }

    None
}

fn is_ascii_word(b: u8) -> bool {
    b.is_ascii_alphanumeric() || b == b'_'
}

fn is_po_char(b: u8) -> bool {
    b.is_ascii_alphanumeric() || b == b'/' || b == b'-'
}

pub fn detect_columns(row: &[String]) -> ColumnMap {
    let mut map = ColumnMap::empty();

    for (idx, cell) in row.iter().enumerate() {
        let h = cell.trim().to_lowercase();
        if h.is_empty() {
            continue;
        }

        if map.name.is_none()
            && starts_with_any(
                &h,
                &[
                    "item",
                    "nama barang",
                    "nama",
                    "barang",
                    "produk",
                    "bahan",
                    "uraian",
                    "deskripsi",
                ],
            )
        {
            map.name = Some(idx);
        } else if map.qty.is_none()
            && starts_with_any(
                &h,
                &[
                    "qty",
                    "jumlah",
                    "jml",
                    "volume",
                    "vol",
                    "pesanan",
                    "order",
                    "kuantitas",
                ],
            )
        {
            map.qty = Some(idx);
        } else if map.unit.is_none() && starts_with_any(&h, &["satuan", "unit", "uom", "kemasan"]) {
            map.unit = Some(idx);
        } else if map.price.is_none()
            && starts_with_any(&h, &["harga satuan", "harga po", "harga", "price", "tarif"])
        {
            map.price = Some(idx);
        } else if map.notes.is_none()
            && starts_with_any(
                &h,
                &["catatan", "keterangan", "ket", "note", "notes", "spesifikasi"],
            )
        {
            map.notes = Some(idx);
        }
    }

    map
}

fn starts_with_any(value: &str, prefixes: &[&str]) -> bool {
    prefixes.iter().any(|prefix| value.starts_with(prefix))
}

pub fn is_total_row(raw_name: &str) -> bool {
    let lower = raw_name.trim().to_lowercase();
    if let Some(rest) = lower.strip_prefix("sub") {
        let trimmed = rest.trim_start();
        if let Some(after) = trimmed.strip_prefix("total") {
            return has_word_boundary(after);
        }
    }

    for prefix in ["grand total", "total"] {
        if let Some(after) = lower.strip_prefix(prefix) {
            return has_word_boundary(after);
        }
    }

    false
}

fn has_word_boundary(after: &str) -> bool {
    match after.chars().next() {
        None => true,
        Some(c) => !(c.is_ascii_alphanumeric() || c == '_'),
    }
}

pub fn round_to(value: f64, decimals: u32) -> f64 {
    let factor = 10_f64.powi(decimals as i32);
    let rounded = (value * factor).round() / factor;
    if rounded == 0.0 {
        0.0
    } else {
        rounded
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn normalizes_ptmas_units_and_keeps_empty_blank() {
        assert_eq!(normalize_unit("KG"), "kg");
        assert_eq!(normalize_unit("px"), "pack");
        assert_eq!(normalize_unit("pck"), "pack");
        assert_eq!(normalize_unit("ltr"), "liter");
        assert_eq!(normalize_unit("klg"), "kaleng");
        assert_eq!(normalize_unit("Ikat "), "ikat");
        assert_eq!(normalize_unit(""), "");
        assert_eq!(normalize_unit("custom"), "custom");
    }

    #[test]
    fn parses_indonesian_and_standard_numbers() {
        assert_eq!(parse_number("15.5"), Some(15.5));
        assert_eq!(parse_number("3,5"), Some(3.5));
        assert_eq!(parse_number("16.500"), Some(16500.0));
        assert_eq!(parse_number("Rp 42.500,50"), Some(42500.5));
        assert_eq!(parse_number("IDR 1.250"), Some(1250.0));
        assert_eq!(parse_number(""), None);
        assert_eq!(parse_number("abc"), None);
    }

    #[test]
    fn detects_columns_and_po_number() {
        let header: Vec<String> = ["No", "Nama Barang", "Qty", "Satuan", "Harga PO", "Catatan"]
            .into_iter()
            .map(String::from)
            .collect();

        assert_eq!(
            detect_columns(&header),
            ColumnMap {
                name: Some(1),
                qty: Some(2),
                unit: Some(3),
                price: Some(4),
                notes: Some(5),
            }
        );
        assert_eq!(
            extract_po_number("Ref: po/rs-01/2026"),
            Some("PO/RS-01/2026".to_string())
        );
        assert_eq!(extract_po_number("PRO-123"), None);
        assert_eq!(extract_po_number("PO/"), None);
    }

    #[test]
    fn collapses_nbsp_and_skips_total_rows() {
        assert_eq!(collapse_whitespace("Ayam\u{00A0}  Dada"), "Ayam Dada");
        assert!(is_total_row("Grand Total"));
        assert!(is_total_row("Sub Total"));
        assert!(is_total_row("subtotal:"));
        assert!(is_total_row("TOTAL"));
        assert!(!is_total_row("Totalin"));
    }
}
