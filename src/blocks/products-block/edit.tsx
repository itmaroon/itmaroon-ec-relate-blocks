import { __ } from "@wordpress/i18n";
import apiFetch from "@wordpress/api-fetch";
import ShopifyFieldSelector from "../../ShopifyFieldSelector";

import {
	PanelBody,
	PanelRow,
	CheckboxControl,
	Notice,
	TextControl,
	RangeControl,
} from "@wordpress/components";
import {
	useBlockProps,
	useInnerBlocksProps,
	InspectorControls,
} from "@wordpress/block-editor";

import { useState, useEffect, useMemo, useRef } from "@wordpress/element";
import { useSelect, useDispatch } from "@wordpress/data";

import {
	serializeBlockTree,
	createBlockTree,
	useRebuildChangeField,
} from "itmar-block-packages";

import "./editor.scss";

import type {
	BlockEditProps,
	ProductField,
	SerializedBlock,
} from "./types";

export default function Edit({
	attributes,
	setAttributes,
	clientId,
}: BlockEditProps) {
	const {
		pickupId,
		categoryArray,
		selectedFields,
		numberOfItems,
		blocksAttributesArray,
	} = attributes;

	    const [siteConfig, setSiteConfig] = useState({
        productPost: "",
        shop_domain: "", configured: false, settings_url: "", mode: "live",
    });
    useEffect(() => {
        let alive = true;
        void apiFetch<typeof siteConfig>({path: "/itmar-ec-relate/v1/site-config"})
            .then(config => { if (alive) setSiteConfig(config); })
            .catch(() => { if (alive) setSiteConfig(value => ({...value, configured: false})); });
        return () => { alive = false; };
    }, []);
// dispatch関数を取得
	const { replaceInnerBlocks } = useDispatch("core/block-editor");

	//スタイルの説明
	const style_disp = [
		__("For landscape images, odd numbers", "itmaroon-ec-relate-blocks"),
		__("For landscape images, even numbers", "itmaroon-ec-relate-blocks"),
		__("For portrait images, odd numbers", "itmaroon-ec-relate-blocks"),
		__("For portrait images, even numbers", "itmaroon-ec-relate-blocks"),
	];

	//インナーブロックのひな型を用意
	const TEMPLATE: unknown[] = [];
	const blockProps = useBlockProps();
	const innerBlocksProps = useInnerBlocksProps(blockProps, {
		allowedBlocks: [
			"itmar/design-group",
			"itmar/design-title",
			"core/image",
			"core/paragraph",
			"itmar/design-button",
		],
		template: TEMPLATE,
		templateLock: false,
	});

	//インナーブロックの取得
	const { innerBlocks, parentBlock, parentId } = useSelect(
		(select) => {
			const { getBlocks, getBlockParents, getBlock } =
				select("core/block-editor");
			const parentIds = getBlockParents(clientId);

			return {
				innerBlocks: getBlocks(clientId),
				parentBlock:
					parentIds.length > 0
						? getBlock(parentIds[parentIds.length - 1])
						: null,
				parentId: parentIds[parentIds.length - 1],
			};
		},
		[clientId],
	);

	//表示フィールド変更によるインナーブロックの再構成
	const sectionCount = 4;
	const emptyTaxonomies = useMemo(() => [], []);
	const domType = parentBlock?.name === "itmar/slide-mv" ? "div" : "form";
	const insert_id =
		parentBlock?.name === "itmar/slide-mv" ? parentId : clientId;
	// Prefer the edited block tree over a possibly stale reconstruction cache.
	const rebuildSnapshot = useMemo(
		() => innerBlocks.length > 0
			? innerBlocks.map(serializeBlockTree)
			: blocksAttributesArray,
		[innerBlocks, blocksAttributesArray],
	);
	useRebuildChangeField(
		rebuildSnapshot,
		selectedFields,
		"product",
		emptyTaxonomies,
		sectionCount,
		domType,
		clientId,
		insert_id,
		"itmaroon_ec_relate_blocks",
	);

	//ブロック属性の更新処理
	const lastSerializedRef = useRef(""); // 前回の内容（文字列）を保持
	useEffect(() => {
		if (!innerBlocks || innerBlocks.length === 0) return;

		const serialized = innerBlocks.map(serializeBlockTree);
		const nextStr = JSON.stringify(serialized);

		// 内容が同じなら setAttributes しない（再レンダリング抑制）
		if (nextStr === lastSerializedRef.current) return;

		lastSerializedRef.current = nextStr;
		setAttributes({ blocksAttributesArray: serialized });
	}, [innerBlocks, setAttributes]);

	//Noticeのインデックス保持
	const [noticeClickedIndex, setNoticeClickedIndex] = useState<number | null>(
		null,
	);
	//貼付け中のフラグ保持
	const [isPastWait, setIsPastWait] = useState(false);
	//ペースト対象のチェック配列
	const [isCopyChecked, setIsCopyChecked] = useState<boolean[]>([]);
	//CheckBoxのイベントハンドラ
	const handleCheckboxChange = (
		index: number,
		newCheckedValue: boolean,
	): void => {
		const updatedIsChecked = [...isCopyChecked];
		updatedIsChecked[index] = newCheckedValue;
		setIsCopyChecked(updatedIsChecked);
	};

	//商品カテゴリの取得
	useEffect(() => {
		let alive = true;

		(async () => {
			try {
				const data = await apiFetch<unknown>({
					path: "/itmar-ec-relate/v1/get-collections",
				});

				if (!alive) return;

				// data が配列じゃないケースも潰す
				const arr = Array.isArray(data) ? data : [];
				setAttributes({ categoryArray: arr });
			} catch (e) {
				// 失敗時のハンドリング（必要なら）
				console.error(e);
			}
		})();
		return () => {
			alive = false;
		};
	}, []);

	return (
		<>
			<InspectorControls>
				<PanelBody title={__("Product settings", "itmaroon-ec-relate-blocks")}>
                    <TextControl label={__("Pickup ID", "itmaroon-ec-relate-blocks")} value={pickupId} onChange={(value) => setAttributes({pickupId: value})} />
                    <Notice status={siteConfig.configured ? "info" : "warning"} isDismissible={false}>
                        <p>{siteConfig.mode === "demo" ? "Playgroundの体験用サイト設定を使用しています。" : `サイトのEC設定を使用します。接続先：${siteConfig.shop_domain || "未設定"} ／ 商品投稿タイプ：${siteConfig.productPost}`}</p>
                        {siteConfig.settings_url && <a href={siteConfig.settings_url} target="_blank" rel="noreferrer">ツール → EC連携設定で設定する</a>}
                    </Notice>
                    <ShopifyFieldSelector
						fieldType="product"
						selectedFields={selectedFields}
						setSelectedFields={(fields: ProductField[]) =>
							setAttributes({ selectedFields: fields })
						}
					/>
					<PanelRow className="itmar_post_blocks_pannel">
						<RangeControl
							value={numberOfItems}
							label={__("Display Num", "itmaroon-ec-relate-blocks")}
							max={30}
							min={1}
							onChange={(val: number | undefined) => {
								if (val !== undefined) setAttributes({ numberOfItems: val });
							}}
						/>
					</PanelRow>
				</PanelBody>
			</InspectorControls>
			<InspectorControls group="styles">
				<PanelBody
					title={__("Unit Style Copy&Past", "itmaroon-ec-relate-blocks")}
				>
					<div className="itmar_post_block_notice">
						{blocksAttributesArray.map(
							(_styleObj: SerializedBlock, index: number) => {
							const copyBtn = {
								label: __("Copy", "itmaroon-ec-relate-blocks"),
								onClick: () => {
									//CopyがクリックされたNoticeの順番を記録
									setNoticeClickedIndex(index);
								},
							};
							const pastBtn = {
								label: isPastWait ? (
									<img
										src={`${itmar_option.plugin_url}/assets/past-wait.gif`}
										alt={__("wait", "itmaroon-ec-relate-blocks")}
										style={{ width: "36px", height: "36px" }} // サイズ調整
									/>
								) : (
									__("Paste", "itmaroon-ec-relate-blocks")
								),
								onClick: () => {
									//貼付け中フラグをオン
									setIsPastWait(true);

									//記録された順番の書式をコピー
									if (noticeClickedIndex !== null) {
										//blocksAttributesArrayのクローンを作成
										const updatedBlocksAttributes = [...blocksAttributesArray];
										//ペースト対象配列にチェックが入った順番のものにペースト
										const newInnerBlocks = [...innerBlocks];
										isCopyChecked.forEach((checked, index) => {
											if (checked) {
												const replaceBlock = createBlockTree(
													blocksAttributesArray[noticeClickedIndex],
												);
												newInnerBlocks[index] = replaceBlock;
												//ブロック属性に格納した配列の要素を入れ替える
												updatedBlocksAttributes[index] =
													blocksAttributesArray[noticeClickedIndex];
											}
										});
										//元のブロックと入れ替え
										replaceInnerBlocks(clientId, newInnerBlocks, false);

										//属性を変更
										setAttributes({
											blocksAttributesArray: updatedBlocksAttributes,
										});

										//貼付け中フラグをオフ
										setIsPastWait(false);
										setNoticeClickedIndex(null); //保持を解除
										//ペースト対象配列の初期化
										setIsCopyChecked(
											Array(blocksAttributesArray.length).fill(false),
										);
									}
								},
							};
							const actions =
								noticeClickedIndex === index ? [pastBtn] : [copyBtn];
							const checkInfo = __(
								"Check the unit to which you want to paste and press the Paste button.",
								"itmaroon-ec-relate-blocks",
							);
							const checkContent =
								noticeClickedIndex !== index ? (
									<CheckboxControl
										label={__("Paste to", "itmaroon-ec-relate-blocks")}
										checked={isCopyChecked[index]}
										onChange={(newVal: boolean) => {
											handleCheckboxChange(index, newVal);
										}}
									/>
								) : (
									<p>{checkInfo}</p>
								);

							return (
								<div className="style_unit" key={index}>
									<Notice
										key={index}
										actions={actions}
										status={
											noticeClickedIndex === index ? "success" : "default"
										}
										isDismissible={false}
									>
										<div>
											<p>{`Unit ${index + 1} Style`}</p>
											<p>{style_disp[index]}</p>
										</div>
									</Notice>
									<div className="past_state">{checkContent}</div>
								</div>
							);
							},
						)}
					</div>
				</PanelBody>
			</InspectorControls>

			<div {...innerBlocksProps} />
		</>
	);
}
