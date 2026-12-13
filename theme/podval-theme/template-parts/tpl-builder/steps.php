<?php
/**
 * Шаги конструктора шаблона: основа, раскладка и фото, надписи, стиль, изделие.
 *
 * Общая разметка для отдельного редактора шаблона (page-tpl-builder.php) и для
 * встроенного режима в конструкторе своего дизайна (page-constructor.php).
 * Узлы и id читает assets/js/tpl-builder.js.
 *
 * @package Podval Print
 *
 * @var array $args { templates: array, c: array }
 */

defined( 'ABSPATH' ) || exit;

$templates = (array) ( $args['templates'] ?? array() );
$c         = (array) ( $args['c'] ?? array() );
?>
				<?php
				/* Заглушка на время сборки шагов. Лежит первым ребёнком и
				   позиционируется абсолютно, чтобы не влиять на раскладку:
				   высоту колонке держит min-height из style-tpl-builder.css.
				   aria-hidden — читать скринридеру тут нечего, настоящие
				   заголовки шагов уже в разметке ниже. */
				?>
				<div class="tplb-steps__boot" aria-hidden="true">
					<span></span><span></span><span></span><span></span>
				</div>


				<!-- Шаг 1: основа -->
				<section class="tplb-step is-open" data-step="base" data-label="<?php echo esc_attr( $c['steps']['base']['label'] ?? 'Основа' ); ?>" data-hint="<?php echo esc_attr( $c['steps']['base']['hint'] ?? '' ); ?>">
					<button type="button" class="tplb-step__head" aria-expanded="true">
						<span class="tplb-step__num">2</span>
						<span class="tplb-step__title">Выберите основу</span>
						<span class="tplb-step__pick" data-pick="base"></span>
						<span class="tplb-step__chevron" aria-hidden="true"></span>
					</button>
					<div class="tplb-step__body">
					<div class="tplb-bases" id="tplb-bases">
						<?php foreach ( $templates as $tpl_id => $tpl ) :
							$preview = podval_tpl_preview_url( $tpl );
							?>
							<button type="button" class="tplb-base" data-tpl="<?php echo esc_attr( $tpl_id ); ?>">
								<span class="tplb-base__img">
									<?php if ( $preview ) : ?>
										<img src="<?php echo esc_url( $preview ); ?>" alt="<?php echo esc_attr( $tpl['title'] ); ?>" loading="lazy" width="300" height="400">
									<?php else : ?>
										<span class="tplb-base__ph" aria-hidden="true"><?php echo esc_html( mb_substr( $tpl['title'], 0, 1 ) ); ?></span>
									<?php endif; ?>
								</span>
								<span class="tplb-base__body">
									<span class="tplb-base__title"><?php echo esc_html( $tpl['title'] ); ?></span>
									<?php if ( ! empty( $tpl['subtitle'] ) ) : ?>
										<span class="tplb-base__sub"><?php echo esc_html( $tpl['subtitle'] ); ?></span>
									<?php endif; ?>
									<span class="tplb-base__photos">
										<?php
										$ph = $tpl['photos'];
										echo esc_html(
											( $ph['min'] === $ph['max'] )
												? $ph['min'] . ' фото'
												: $ph['min'] . '–' . $ph['max'] . ' фото'
										);
										?>
									</span>
								</span>
							</button>
						<?php endforeach; ?>
					</div>

						<div class="tplb-step__nav"><button type="button" class="tplb-step__next" hidden></button></div>
					</div>
				</section>

				<!-- Шаг 3: раскладка + фото.
				     Раньше это были два отдельных шага, и между ними стояли
				     «Надписи»: человек выбирал раскладку, а следующим экраном
				     ему предлагали писать текст — по замерам поведения там и
				     возникал ступор. Фото стоят сразу за раскладкой: выбор
				     сетки логично продолжается её заполнением, и макет с
				     собственными кадрами человек видит до всякого текста.

				     Шаг показывается ВСЕГДА, в отличие от прежнего
				     `step('layout', keys.length > 1)`. У движков letters и
				     single раскладок нет вовсе, шаг скрывался целиком — и
				     вместе с ним исчезла бы загрузка фото. Прячется теперь
				     только сетка плиток внутри (renderLayouts), а заголовок
				     переключается на «Ваши фото», чтобы не обещать выбор,
				     которого в шаге не будет. -->
				<section class="tplb-step tplb-step--media" data-step="layout" data-label="<?php echo esc_attr( $c['steps']['layout']['label'] ?? 'Фото' ); ?>" data-hint="<?php echo esc_attr( $c['steps']['layout']['hint'] ?? '' ); ?>" hidden>
					<button type="button" class="tplb-step__head" aria-expanded="false">
						<span class="tplb-step__num">3</span>
						<span class="tplb-step__title" id="tplb-media-title">Раскладка и фото</span>
						<span class="tplb-step__pick" data-pick="layout"></span>
						<span class="tplb-step__thumbs" id="tplb-head-thumbs" aria-hidden="true"></span>
						<span class="tplb-step__counter" id="tplb-photo-counter"></span>
						<span class="tplb-step__chevron" aria-hidden="true"></span>
					</button>
					<div class="tplb-step__body">
						<?php
						/* Поля надписей у шаблонов с `merge_texts` (слово из фото):
						   слово задаёт число и подписи слотов, поэтому стоит прямо
						   над ними. Остальные шаблоны рендерят поля в «Надписях». */
						?>
						<div class="tplb-fields tplb-fields--media" id="tplb-media-texts" hidden></div>

						<div class="tplb-layouts" id="tplb-layouts"></div>

						<?php /* Шаблон из букв: карточки букв, крупный кадр выбранной, масштаб, Ч/б.
						   Собирает renderLetterPanel() в tpl-builder.js; у остальных шаблонов пусто. */ ?>
						<div class="tplb-lt" id="tplb-letters" hidden></div>

						<div class="tplb-drop" id="tplb-drop">
							<input type="file" id="tplb-file" accept="image/jpeg,image/png,image/webp" multiple hidden>
							<button type="button" class="tplb-drop__btn" id="tplb-drop-btn">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="18" height="18" aria-hidden="true"><path d="M12 16V4m0 0L8 8m4-4 4 4"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
								Загрузить фото
							</button>
							<span class="tplb-drop__hint">JPG, PNG или WEBP, до 25 МБ. Можно сразу несколько.</span>
						</div>

						<div class="tplb-slots" id="tplb-slots"></div>

						<label class="tplb-later" id="tplb-later">
							<input type="checkbox" id="tplb-later-input">
							<span class="tplb-later__body">
								<span class="tplb-later__title">Пришлю фото позже</span>
								<span class="tplb-later__hint">Свяжемся в Telegram, чтобы подтвердить заказ — фото можно прислать туда.</span>
							</span>
						</label>

						<div class="tplb-styles tplb-styles--tone" id="tplb-tone"></div>

						<p class="tplb-crop-note">
							Нажмите на фото в макете или на значок кадра, чтобы приблизить его
							и выбрать, какая часть попадёт в рамку. Перед печатью дизайнер
							проверит макет и пришлёт его на согласование.
						</p>

						<div class="tplb-step__nav"><button type="button" class="tplb-step__next" hidden></button></div>
					</div>
				</section>

				<!-- Шаг 4: тексты -->
				<section class="tplb-step" data-step="texts" data-label="<?php echo esc_attr( $c['steps']['texts']['label'] ?? 'Текст' ); ?>" data-hint="<?php echo esc_attr( $c['steps']['texts']['hint'] ?? '' ); ?>" hidden>
					<button type="button" class="tplb-step__head" aria-expanded="false">
						<span class="tplb-step__num">4</span>
						<span class="tplb-step__title">Надписи</span>
						<span class="tplb-step__pick" data-pick="texts"></span>
						<span class="tplb-step__chevron" aria-hidden="true"></span>
					</button>
					<div class="tplb-step__body">
						<div class="tplb-fields" id="tplb-texts"></div>

						<div class="tplb-step__nav"><button type="button" class="tplb-step__next" hidden></button></div>
					</div>
				</section>

				<!-- Стиль: переключатели вида принта, не привязанные к полю текста и не про фото.
				     Шаг скрыт, если у основы таких нет. -->
				<section class="tplb-step" data-step="style" data-label="<?php echo esc_attr( $c['steps']['style']['label'] ?? 'Стиль' ); ?>" data-hint="<?php echo esc_attr( $c['steps']['style']['hint'] ?? '' ); ?>" hidden>
					<button type="button" class="tplb-step__head" aria-expanded="false">
						<span class="tplb-step__num">5</span>
						<span class="tplb-step__title"><?php echo esc_html( $c['steps']['style']['label'] ?? 'Стиль' ); ?></span>
						<span class="tplb-step__pick" data-pick="style"></span>
						<span class="tplb-step__chevron" aria-hidden="true"></span>
					</button>
					<div class="tplb-step__body">
						<div class="tplb-styles" id="tplb-styles"></div>

						<div class="tplb-step__nav"><button type="button" class="tplb-step__next" hidden></button></div>
					</div>
				</section>

				<!-- Изделие — последним шагом, как в макете design/screens/TemplateEditor.html:
				     цвет и размер приходят с карточки или по умолчанию, превью рисуется сразу. -->
				<section class="tplb-step" data-step="garment" data-label="<?php echo esc_attr( $c['steps']['garment']['label'] ?? 'Изделие' ); ?>" data-hint="<?php echo esc_attr( $c['steps']['garment']['hint'] ?? '' ); ?>">
					<button type="button" class="tplb-step__head" aria-expanded="false">
						<span class="tplb-step__num">1</span>
						<span class="tplb-step__title">Футболка</span>
						<span class="tplb-step__pick" data-pick="garment"></span>
						<span class="tplb-step__chevron" aria-hidden="true"></span>
					</button>
					<div class="tplb-step__body">
					<div class="tplb-garment" id="tplb-garment"></div>
					<div class="tplb-addons" id="tplb-addons"></div>
						<div class="tplb-step__nav"><button type="button" class="tplb-step__next" hidden></button></div>
					</div>
				</section>

