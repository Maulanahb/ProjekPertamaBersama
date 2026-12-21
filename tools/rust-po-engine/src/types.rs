use serde::Serialize;

#[derive(Debug, Clone, PartialEq, Serialize)]
pub struct ParsedItem {
    pub raw_name: String,
    pub quantity: f64,
    pub unit: String,
    pub po_unit_price: Option<f64>,
    pub notes: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Serialize)]
pub struct ParsedPo {
    pub external_po_number: Option<String>,
    pub header_lines: Vec<String>,
    pub items: Vec<ParsedItem>,
    pub parser_engine: String,
    pub warnings: Vec<String>,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub struct ColumnMap {
    pub name: Option<usize>,
    pub qty: Option<usize>,
    pub unit: Option<usize>,
    pub price: Option<usize>,
    pub notes: Option<usize>,
}

impl ColumnMap {
    pub const fn empty() -> Self {
        Self {
            name: None,
            qty: None,
            unit: None,
            price: None,
            notes: None,
        }
    }

    pub const fn default_positional() -> Self {
        Self {
            name: Some(0),
            qty: Some(1),
            unit: Some(2),
            price: Some(3),
            notes: Some(4),
        }
    }
}
