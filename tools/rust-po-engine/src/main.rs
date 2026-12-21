mod csv_parser;
mod normalize;
mod types;

use std::path::Path;
use std::process::ExitCode;

fn main() -> ExitCode {
    let Some(path) = std::env::args_os().nth(1) else {
        eprintln!("Penggunaan: rust-po-engine <path-csv>");
        return ExitCode::FAILURE;
    };

    match csv_parser::parse_csv_file(Path::new(&path)) {
        Ok(parsed) => match serde_json::to_string(&parsed) {
            Ok(json) => {
                println!("{json}");
                ExitCode::SUCCESS
            }
            Err(err) => {
                eprintln!("gagal serialisasi JSON: {err}");
                ExitCode::FAILURE
            }
        },
        Err(err) => {
            eprintln!("{err}");
            ExitCode::FAILURE
        }
    }
}
