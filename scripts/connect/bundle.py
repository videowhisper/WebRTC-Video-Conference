#!/usr/bin/env python3
"""Build self-contained Connect bundles for the streaming and Bonus Pro workflows."""

import argparse
from hashlib import sha256
import json
from pathlib import Path
import re

HERE = Path(__file__).resolve().parent
PRODUCTS = json.loads((HERE / "products.json").read_text())
PLACEHOLDER = re.compile(r"\{\{([A-Z_]+)\}\}")


def render(slug: str) -> tuple[bytes, bytes]:
    product = PRODUCTS[slug]
    core = (HERE / "core.php.in").read_text()
    adapter = (HERE / "adapters" / (product["workflow"] + ".php.in")).read_text()
    css = (HERE / "connection.css").read_bytes()
    revision = sha256(core.encode() + adapter.encode() + css + json.dumps(product, sort_keys=True).encode()).hexdigest()[:12]
    substitutions = {
        "REVISION": revision,
        "DOMAIN": slug,
        "SLUG": slug,
        "KEY": slug.replace("-", "_"),
        "NAMESPACE": product["namespace"],
    }
    if product["workflow"] == "bonus":
        substitutions.update({key.upper(): product[key] for key in ("name", "page", "screen", "action", "refresh")})
        substitutions["PARENTS"] = "array( " + ", ".join(repr(parent) for parent in product["legacy_parents"]) + " )"
        substitutions["PRODUCT_TYPE"] = "plugin"
    template = adapter.replace("{{CORE}}", core)
    return PLACEHOLDER.sub(lambda match: substitutions[match[1]], template).encode(), css


def build(slug: str, root: Path, check: bool) -> None:
    product = PRODUCTS[slug]
    if not (root / product["entry"]).is_file():
        raise SystemExit(f"Missing the {slug} entry point in {root}")
    target = root / product["bundle"]
    php, css = render(slug)
    for path, expected in ((target, php), (target.with_suffix(".css"), css)):
        if check:
            if not path.is_file() or path.read_bytes() != expected:
                raise SystemExit(f"Regenerate {path} from the Connect source before packaging.")
        else:
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(expected)
    print(f"{slug} Connect {product['workflow']} bundle {'verified' if check else 'generated'}")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("product", choices=PRODUCTS)
    parser.add_argument("--root", type=Path, help="Generate against a separate product checkout")
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    build(args.product, args.root or HERE.parents[1] / PRODUCTS[args.product]["source"], args.check)


if __name__ == "__main__":
    main()
