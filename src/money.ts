import type { EstimatedCost, MoneyAmount } from "./types";

function displayLocale(): string {
	return typeof document !== "undefined" && document.documentElement.lang
		? document.documentElement.lang
		: "ja-JP";
}

/** MoneyV2 keeps its currency and the currency's standard decimal precision. */
export function formatShopifyMoney(
	value: unknown,
	locale = displayLocale(),
): string | null {
	if (typeof value !== "object" || value === null || !("amount" in value)) {
		return null;
	}
	const { amount, currencyCode } = value as MoneyAmount;
	if (
		(typeof amount !== "string" && typeof amount !== "number") ||
		(typeof amount === "string" && amount.trim() === "") ||
		!Number.isFinite(Number(amount))
	) {
		return "";
	}
	const currency =
		typeof currencyCode === "string" ? currencyCode.trim().toUpperCase() : "";
	const options: Intl.NumberFormatOptions = /^[A-Z]{3}$/.test(currency)
		? { style: "currency", currency, currencyDisplay: "code" }
		: { style: "decimal", maximumFractionDigits: 20 };
	try {
		return new Intl.NumberFormat(locale, options).format(Number(amount));
	} catch {
		return new Intl.NumberFormat("ja-JP", options).format(Number(amount));
	}
}

/** Empty carts retain a known currency; missing tax becomes zero in that currency. */
export function cartMoneyValues(
	cost: EstimatedCost | null | undefined,
	hasItems: boolean,
	previousCurrency?: string,
): {
	currencyCode?: string;
	subtotal: MoneyAmount;
	tax: MoneyAmount;
	total: MoneyAmount;
} {
	const currencyCode =
		cost?.totalAmount?.currencyCode ||
		cost?.subtotalAmount?.currencyCode ||
		cost?.totalTaxAmount?.currencyCode ||
		previousCurrency;
	const money = (value: MoneyAmount | null | undefined): MoneyAmount => ({
		amount: hasItems ? value?.amount ?? 0 : 0,
		currencyCode: value?.currencyCode || currencyCode,
	});
	return {
		currencyCode,
		subtotal: money(cost?.subtotalAmount),
		tax: money(cost?.totalTaxAmount),
		total: money(cost?.totalAmount),
	};
}
