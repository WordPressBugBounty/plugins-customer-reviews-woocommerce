<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CR_Qna' ) ) :

	class CR_Qna {

		public const DEFAULT_PER_PAGE = 5;

		private $search = '';
		private $duplicate_answer;

		public function __construct() {
			if( 'yes' === get_option( 'ivole_questions_answers', 'no' ) ) {
				add_action( 'wp_enqueue_scripts', array( $this, 'recaptcha_script' ) );
				add_filter( 'woocommerce_product_tabs', array( $this, 'create_qna_tab' ) );
				add_action( 'wp_ajax_cr_new_qna', array( $this, 'new_qna' ) );
				add_action( 'wp_ajax_nopriv_cr_new_qna', array( $this, 'new_qna' ) );
				add_action( 'wp_ajax_cr_vote_question', array( $this, 'vote_q_registered' ) );
				add_action( 'wp_ajax_nopriv_cr_vote_question', array( $this, 'vote_q_unregistered' ) );
				add_action( 'wp_ajax_cr_show_more_qna', array( $this, 'show_more_qna' ) );
				add_action( 'wp_ajax_nopriv_cr_show_more_qna', array( $this, 'show_more_qna' ) );
				add_action( 'comment_post', array( $this, 'comment_post_qna' ), 10, 3 );
				if( 'yes' === get_option( 'ivole_qna_count', 'no' ) ) {
					add_action( 'wc_get_template', array( $this, 'show_qna_count' ), 10, 5 );
				}
				add_action( 'transition_comment_status', array( $this, 'qna_approved' ), 10, 3 );
			}
			add_filter( 'preprocess_comment', array( $this, 'update_answer_type' ) );
			add_action( 'pre_get_comments', array( $this, 'filter_out_qna' ) );
			add_action( 'wp_insert_comment', array( $this, 'clear_qna_cache' ), 10, 1 );
			add_action( 'wp_set_comment_status', array( $this, 'clear_qna_cache' ), 10, 1 );
			add_action( 'edit_comment', array( $this, 'clear_qna_cache' ), 10, 1 );
			add_action( 'delete_comment', array( $this, 'clear_qna_cache' ), 10, 1 );
		}

		public function create_qna_tab( $tabs ) {
			$tab_title = __( 'Q & A', 'customer-reviews-woocommerce' );
			$args = $this->get_args();
			$qna_count = $this->get_qna_count( $args );
			if( $qna_count ) {
				$tab_title = sprintf( __( 'Q & A (%d)', 'customer-reviews-woocommerce' ), $qna_count );
			}
			$tabs['cr_qna'] = array(
				'title' 	=> apply_filters( 'cr_qna_tab_title', $tab_title ),
				'priority' 	=> apply_filters( 'cr_qna_tab_priority', 40 ),
				'callback' 	=> array( $this, 'display_qna_tab' )
			);
			return $tabs;
		}

		public function display_qna_tab( $attributes = null ) {
			$per_page = self::DEFAULT_PER_PAGE;
			if ( isset( $attributes['show_more'] ) && '' !== $attributes['show_more'] ) {
				$per_page = $this->validate_per_page( $attributes['show_more'] );
				if ( false === $per_page ) {
					$per_page = self::DEFAULT_PER_PAGE;
				}
			}
			if ( isset( $attributes['show_more'] ) ) {
				$attributes['show_more'] = $per_page;
			}
			$args = $this->get_args( $attributes );
			if ( is_wp_error( $args ) ) {
				wc_print_notice( $args->get_error_message(), 'error' );
				return;
			}
			if( $args ) {
				$cr_post_id = get_the_ID();
				$cr_product = wc_get_product( $cr_post_id );
				$cr_item_name = '';
				$cr_item_pic = false;
				$cr_qna_permissions = '';
				$cr_qna_login = '';
				$cr_qna_checkbox = false;
				$cr_qna_checkbox_text = CR_Qna_Settings::get_default_qna_checkbox_text();
				if ( $cr_product ) {
					$cr_item_name = $cr_product->get_name();
					$cr_item_pic = wp_get_attachment_image_url( $cr_product->get_image_id(), 'thumbnail', false );
				}
				$qna = $this->get_qna( $args, 0, $this->get_per_page( $per_page ) );
				$total_qna = $this->get_qna_count( $args );
				$cr_qna_settings = CR_Qna_Settings::get_qna_settings();
				if ( $cr_qna_settings && is_array( $cr_qna_settings ) ) {
					if ( isset( $cr_qna_settings['qna_perm'] ) ) {
						$cr_qna_permissions = $cr_qna_settings['qna_perm'];
					}
					if ( isset( $cr_qna_settings['login'] ) ) {
						$cr_qna_login = $cr_qna_settings['login'];
					}
					if ( isset( $cr_qna_settings['checkbox'] ) ) {
						$cr_qna_checkbox = $cr_qna_settings['checkbox'] ? true : false;
					}
					if ( isset( $cr_qna_settings['chbx_text'] ) && $cr_qna_settings['chbx_text'] ) {
						$cr_qna_checkbox_text = $cr_qna_settings['chbx_text'];
					}
				}
				$cr_qna_checkbox_text = wp_specialchars_decode( $cr_qna_checkbox_text, ENT_QUOTES );
				$captcha_settings = CR_Captcha::get_settings( CR_Captcha::CONTEXT_QNA );
				$cr_recaptcha = self::is_captcha_enabled() && CR_Captcha::TYPE_RECAPTCHA3 === $captcha_settings['type'] ? $captcha_settings['site_key'] : '';
				if ( self::is_captcha_enabled() ) {
					CR_Captcha::register_scripts( CR_Trust_Badge::get_badge_language() );
					CR_Captcha::enqueue_scripts( CR_Captcha::CONTEXT_QNA );
				}
				$template = wc_locate_template(
					'qna-tab.php',
					'customer-reviews-woocommerce',
					__DIR__ . '/../../templates/'
				);
				include( $template );
			}
		}

		private function validate_per_page( $per_page ) {
			return filter_var(
				$per_page,
				FILTER_VALIDATE_INT,
				array( 'options' => array( 'min_range' => 1, 'max_range' => 1000 ) )
			);
		}

		private function get_per_page( $per_page = self::DEFAULT_PER_PAGE ) {
			return apply_filters( 'cr_qna_per_page', $per_page );
		}

		public function get_qna( $args, $page, $per_page = null ) {
			$per_page = $per_page ?? $this->get_per_page();

			if( 0 < strlen( $this->search ) ) {
				return $this->get_search_qna( $args, $page, $per_page );
			}

			$args['number'] = $per_page;
			$args['offset'] = $page * $per_page;
			$args['parent'] = 0;
			return $this->format_qna( get_comments( $args ) );
		}

		private function get_search_qna( $args, $page, $per_page, &$total_qna = null ) {
			// An answer can match the search even if its author did not ask the question.
			$authors = array_fill_keys( $args['author__in'] ?? array(), true );
			unset( $args['author__in'] );
			$questions = array();

			foreach ( get_comments( $args ) as $question ) {
				if ( 0 !== (int) $question->comment_parent ) {
					$parent = get_comment( $question->comment_parent );
					if (
						! $parent ||
						'1' !== (string) $parent->comment_approved ||
						0 !== (int) $parent->comment_parent ||
						'cr_qna' !== $parent->comment_type ||
						(int) $question->comment_post_ID !== (int) $parent->comment_post_ID
					) {
						continue;
					}
					$question = $parent;
				}
				if ( ! $authors || isset( $authors[$question->user_id] ) ) {
					$questions[$question->comment_ID] = $question;
				}
			}
			$total_qna = count( $questions );
			return array_values( $this->format_qna( array_slice( $questions, $page * $per_page, $per_page ) ) );
		}

		private function format_qna( $qna ) {
			$return_qna = array();
			$is_search = 0 < strlen( $this->search );

			foreach ( $qna as $q ) {
				$question_content = $is_search
					? $this->highlight_search_text( $q->comment_content )
					: esc_html( sanitize_textarea_field( $q->comment_content ) );
				$ans = $q->get_children( array(
					'type' => 'cr_qna',
					'format' => 'tree',
					'status' => 'approve',
					'hierarchical' => false,
					'orderby' => 'date',
					'order' => 'ASC'
				) );
				$return_ans = array();
				foreach ($ans as $a) {
					$author_type = 0;
					if ( CR_Reviews::cr_review_is_from_verified_owner( $a ) ) {
						$author_type = 2;
					}
					if ( isset( $a->user_id ) ) {
						if ( user_can( $a->user_id, 'manage_woocommerce' ) ) {
							$author_type = 1;
						}
					}

					$answer_content = $is_search
						? $this->highlight_search_text( $a->comment_content )
						: wpautop( wp_kses( $a->comment_content, wp_kses_allowed_html( 'post' ) ) );
					$return_ans[] = array(
						'id' => $a->comment_ID,
						'answer' => $answer_content,
						'author' => sanitize_text_field( get_comment_author( $a ) ),
						'date' => $a->comment_date,
						'author_type' => $author_type
					);
				}
				$return_qna[$q->comment_ID] = array(
					'id' => $q->comment_ID,
					'question' => $question_content,
					'author' => sanitize_text_field( get_comment_author( $q ) ),
					'date' => $q->comment_date,
					'answers' => $return_ans,
					'votes' => $this->get_q_votes( $q->comment_ID ),
					'post' => $q->comment_post_ID
				);
			}
			return $return_qna;
		}

		public function new_qna() {
			$return = array(
				'code' => 2,
				'description' => __( 'Data validation error.', 'customer-reviews-woocommerce' ),
				'button' => __( 'OK', 'customer-reviews-woocommerce' )
			);
			$error_button = __( 'Try again', 'customer-reviews-woocommerce' );
			$success_button = __( 'Continue', 'customer-reviews-woocommerce' );
			$permissions = CR_Qna_Settings::get_qna_permissions();
			if (
				'anybody' === $permissions ||
				( 'registered' === $permissions && is_user_logged_in() )
			) {
				if (
					isset( $_POST['crNonce'] ) &&
					wp_verify_nonce( $_POST['crNonce'], "cr_qna" )
				) {
					if ( isset( $_POST['currentPostID'] ) ) {
						$product_id = intval( $_POST['currentPostID'] );
						$question_id = 0;
						if( isset( $_POST['questionID'] ) && 0 < intval( $_POST['questionID'] ) ) {
							$question_id = intval( $_POST['questionID'] );
							if( isset( $_POST['productID'] ) && 0 < intval( $_POST['productID'] ) ) {
								$product_id = intval( $_POST['productID'] );
							}
							$parent = get_comment( $question_id );
							if (
								! $parent ||
								'cr_qna' !== $parent->comment_type ||
								0 !== intval( $parent->comment_parent ) ||
								$product_id !== intval( $parent->comment_post_ID ) ||
								! in_array( (string) $parent->comment_approved, array( '0', '1' ), true )
							) {
								$return['description'] = __( 'The answer could not be added because the question is invalid or unavailable.', 'customer-reviews-woocommerce' );
								$return['button'] = $error_button;
								wp_send_json( $return );
							}
						}
						if( 0 < $product_id ) {
							$captcha_correct = true;
							if ( self::is_captcha_enabled() ) {
								$token = isset( $_POST['cptcha'] ) ? sanitize_text_field( wp_unslash( $_POST['cptcha'] ) ) : '';
								if ( ! $token || ! CR_Captcha::verify( $token, CR_Captcha::CONTEXT_QNA ) ) {
									$captcha_correct = false;
									$return['code'] = $token ? 3 : 4;
									$return['description'] = __( 'Captcha verification failed. Please try again.', 'customer-reviews-woocommerce' );
									$return['button'] = $error_button;
								}
							}
							if ( $captcha_correct ) {
								$data_is_available = true;
								$question = '';
								$name = '';
								$email = '';
								if( isset( $_POST['text'] ) ) {
									$question = sanitize_textarea_field( trim( $_POST['text'] ) );
								}
								if( isset( $_POST['name'] ) ) {
									$name = sanitize_text_field( trim( $_POST['name'] ) );
								}
								if( isset( $_POST['email'] ) ) {
									$email = sanitize_email( trim( $_POST['email'] ) );
								}
								if( $question && $name && is_email( $email ) ) {
									$commentdata = array(
										'comment_author' => $name,
										'comment_author_email' => $email,
										'comment_author_url' => '',
										'comment_content' => $question,
										'comment_type' => 'cr_qna',
										'comment_post_ID' => $product_id,
										'comment_parent' => $question_id,
										'user_id' => get_current_user_id()
									);
									add_filter( 'pre_comment_approved', array( $this, 'is_comment_approved' ), 10, 2 );
									$this->duplicate_answer = ( 0 < $question_id ) ? true : false;
									add_filter( 'comment_duplicate_message', array( $this, 'duplicate_message' ) );
									$result = wp_new_comment( $commentdata, true );
									remove_filter( 'comment_duplicate_message', array( $this, 'duplicate_message' ) );
									remove_filter( 'pre_comment_approved', array( $this, 'is_comment_approved' ), 10 );
									if( 0 < $question_id ) {
										$error_description = __( 'An error when adding the answer.', 'customer-reviews-woocommerce' );
										$success_description = __( 'The answer was successfully added.', 'customer-reviews-woocommerce' );
									} else {
										$error_description = __( 'An error when adding the question.', 'customer-reviews-woocommerce' );
										$success_description = __( 'The question was successfully added.', 'customer-reviews-woocommerce' );
									}
									if( ! $result || is_wp_error( $result ) ) {
										if( is_wp_error( $result ) ) {
											$error_description = $result->get_error_message();
										}
										$return = array(
											'code' => 1,
											'description' => $error_description,
											'button' => $error_button
										);
									} else {
										$return = array(
											'code' => 0,
											'description' => $success_description,
											'button' => $success_button
										);
									}
								}
							}
						}
					}
				} else {
					$return['description'] = __( 'Nonce validation error', 'customer-reviews-woocommerce' );
					$return['button'] = $error_button;
				}
			} else {
				$return['description'] = __( 'No authorization to ask or answer questions', 'customer-reviews-woocommerce' );
				$return['button'] = $error_button;
			}
			wp_send_json( $return );
		}

		public function update_answer_type( $commentdata ) {
			// if a new comment is a reply to a question, then set its type to 'cr_qna'
			if( isset( $commentdata['comment_parent'] ) && 0 < $commentdata['comment_parent'] ) {
				if( 'cr_qna' === get_comment_type( $commentdata['comment_parent'] ) ) {
					$commentdata['comment_type'] = 'cr_qna';
				}
			}
			return $commentdata;
		}

		private function get_qna_count( $args ) {
			$count = 0;
			if( $args ) {
				// fetch questions
				$args['parent'] = 0;
				$args['count'] = true;
				$qna_count = get_comments( $args );
				if( $qna_count ) {
					$count = intval( $qna_count );
				}
			}
			return $count;
		}

		public function recaptcha_script() {
			if ( self::is_captcha_enabled() ) {
				CR_Captcha::register_scripts( CR_Trust_Badge::get_badge_language() );
			}
		}

		public function filter_out_qna( &$query ) {
			if( is_product() ) {
				if( isset( $query->query_vars ) && isset( $query->query_vars['type'] ) && 'cr_qna' !== $query->query_vars['type'] ) {
					if( isset( $query->query_vars['type__not_in'] ) && is_array( $query->query_vars['type__not_in'] ) ) {
						$query->query_vars['type__not_in'][] = 'cr_qna';
					} else {
						$query->query_vars['type__not_in'] = array( 'cr_qna' );
					}
				}
			}
		}

		public function vote_q_registered() {
			$undo_existing_vote = false;
			$comment_id = intval( $_POST['reviewID'] );
			$upvote = intval( $_POST['upvote'] );
			$registered_upvoters = get_comment_meta( $comment_id, 'cr_question_reg_upvoters', true );
			$registered_downvoters = get_comment_meta( $comment_id, 'cr_question_reg_downvoters', true );
			$current_user = get_current_user_id();
			// check if this registered user has already upvoted this review
			if( !empty( $registered_upvoters ) ) {
				$registered_upvoters = maybe_unserialize( $registered_upvoters );
				if( is_array( $registered_upvoters ) ) {
					$registered_upvoters_count = count( $registered_upvoters );
					$index_upvoters = -1;
					for($i = 0; $i < $registered_upvoters_count; $i++ ) {
						if ( $current_user === $registered_upvoters[$i] ) {
							if ( 0 < $upvote ) {
								// upvote request, undo because this user has already upvoted this review earlier
								$undo_existing_vote = true;
							}
							$index_upvoters = $i;
							break;
						}
					}
					if( 0 <= $index_upvoters ) {
						array_splice( $registered_upvoters, $index_upvoters, 1 );
					}
				} else {
					$registered_upvoters = array();
				}
			} else {
				$registered_upvoters = array();
			}
			// check if this registered user has already downvoted this review
			if( !empty( $registered_downvoters ) ) {
				$registered_downvoters = maybe_unserialize( $registered_downvoters );
				if( is_array( $registered_downvoters ) ) {
					$registered_downvoters_count = count( $registered_downvoters );
					$index_downvoters = -1;
					for($i = 0; $i < $registered_downvoters_count; $i++ ) {
						if ( $current_user === $registered_downvoters[$i] ) {
							if ( 0 >= $upvote ) {
								// downvote request, undo because this user has already downvoted this review earlier
								$undo_existing_vote = true;
							}
							$index_downvoters = $i;
							break;
						}
					}
					if( 0 <= $index_downvoters ) {
						array_splice( $registered_downvoters, $index_downvoters, 1 );
					}
				} else {
					$registered_downvoters = array();
				}
			} else {
				$registered_downvoters = array();
			}

			//update arrays of registered upvoters and downvoters
			if ( ! $undo_existing_vote ) {
				if ( 0 < $upvote ) {
					$registered_upvoters[] = $current_user;
				} else {
					$registered_downvoters[] = $current_user;
				}
			}
			update_comment_meta( $comment_id, 'cr_question_reg_upvoters', $registered_upvoters );
			update_comment_meta( $comment_id, 'cr_question_reg_downvoters', $registered_downvoters );
			$votes = $this->get_q_votes( $comment_id );
			$this->send_q_votes( $comment_id, $votes );
			// compatibility with W3 Total Cache plugin
			// clear DB cache to make sure that count of upvotes is immediately updated
			if( function_exists( 'w3tc_dbcache_flush' ) ) {
				w3tc_dbcache_flush();
			}
			wp_send_json( array( 'code' => 0, 'votes' => $votes ) );
		}

		public function send_q_votes( $comment_id, $votes ) {
			$comment = get_comment( $comment_id );
			if( $comment ) {
				update_comment_meta( $comment_id, 'cr_question_votes', $votes['upvotes'] - $votes['downvotes'] );
				$product_id = $comment->comment_post_ID;
				//clear WP Super Cache after voting
				if( function_exists( 'wpsc_delete_post_cache' ) ) {
					wpsc_delete_post_cache( $product_id );
				}
				//clear W3TC after voting
				if( function_exists( 'w3tc_flush_post' ) ) {
					w3tc_flush_post( $product_id );
				}
			}
		}

		public function get_q_votes( $comment_id, $ajax = false ) {
			$r_upvotes = 0;
			$r_downvotes = 0;
			$u_upvotes = 0;
			$u_downvotes = 0;
			$current = 0;
			$registered_upvoters = get_comment_meta( $comment_id, 'cr_question_reg_upvoters', true );
			$registered_downvoters = get_comment_meta( $comment_id, 'cr_question_reg_downvoters', true );
			$unregistered_upvoters = get_comment_meta( $comment_id, 'cr_question_unreg_upvoters', true );
			$unregistered_downvoters = get_comment_meta( $comment_id, 'cr_question_unreg_downvoters', true );

			if( !empty( $registered_upvoters ) ) {
				$registered_upvoters = maybe_unserialize( $registered_upvoters );
				if( is_array( $registered_upvoters ) ) {
					$r_upvotes = count( $registered_upvoters );
				}
			}

			if( !empty( $registered_downvoters ) ) {
				$registered_downvoters = maybe_unserialize( $registered_downvoters );
				if( is_array( $registered_downvoters ) ) {
					$r_downvotes = count( $registered_downvoters );
				}
			}

			if( !empty( $unregistered_upvoters ) ) {
				$unregistered_upvoters = maybe_unserialize( $unregistered_upvoters );
				if( is_array( $unregistered_upvoters ) ) {
					$u_upvotes = count( $unregistered_upvoters );
				}
			}

			if( !empty( $unregistered_downvoters ) ) {
				$unregistered_downvoters = maybe_unserialize( $unregistered_downvoters );
				if( is_array( $unregistered_downvoters ) ) {
					$u_downvotes = count( $unregistered_downvoters );
				}
			}

			$current_user = get_current_user_id();
			if( $current_user ) {
				if( is_array( $registered_upvoters ) ) {
					$r_upvoters_flip = array_flip( $registered_upvoters );
					if( isset( $r_upvoters_flip[$current_user] ) ) {
						$current = 1;
					}
				}
				if( 0 === $current && is_array( $registered_downvoters ) ) {
					$r_downvoters_flip = array_flip( $registered_downvoters );
					if( isset( $r_downvoters_flip[$current_user] ) ) {
						$current = -1;
					}
				}
			} else {
				$ip = $_SERVER['REMOTE_ADDR'];
				if( is_array( $unregistered_upvoters ) ) {
					$u_upvoters_flip = array_flip( $unregistered_upvoters );
					if( isset( $u_upvoters_flip[$ip] ) ) {
						$current = 1;
					}
				}
				if( 0 === $current && is_array( $unregistered_downvoters ) ) {
					$u_downvoters_flip = array_flip( $unregistered_downvoters );
					if( isset( $u_downvoters_flip[$ip] ) ) {
						$current = -1;
					}
				}
				if( 0 === $current && ! $ajax ) {
					if( isset( $_COOKIE['cr_question_upvote'] ) ) {
						$upcomment_ids = json_decode( $_COOKIE['cr_question_upvote'], true );
						if( is_array( $upcomment_ids ) ) {
							$upcomment_ids_flip = array_flip( $upcomment_ids );
							if( isset( $upcomment_ids_flip[$comment_id] ) ) {
								$current = 1;
							}
						}
						if( 0 === $current ) {
							$downcomment_ids = json_decode( $_COOKIE['cr_question_downvote'], true );
							if( is_array( $downcomment_ids ) ) {
								$downcomment_ids_flip = array_flip( $downcomment_ids );
								if( isset( $downcomment_ids_flip[$comment_id] ) ) {
									$current = -1;
								}
							}
						}
					}
				}
			}

			$votes = array(
				'upvotes' => $r_upvotes + $u_upvotes,
				'downvotes' => $r_downvotes + $u_downvotes,
				'total' => $r_upvotes + $r_downvotes + $u_upvotes + $u_downvotes,
				'current' => $current
			);
			return $votes;
		}

		public function vote_q_unregistered() {
			$ip = $_SERVER['REMOTE_ADDR'];
			$comment_id = intval( $_POST['reviewID'] );
			$upvote = intval( $_POST['upvote'] );
			$undo_existing_cookie_vote = false;
			$undo_existing_ip_vote = false;

			// check (via cookie) if this unregistered user has already upvoted this review
			if( isset( $_COOKIE['cr_question_upvote'] ) ) {
				$upcomment_ids = json_decode( $_COOKIE['cr_question_upvote'], true );
				if( is_array( $upcomment_ids ) ) {
					$upcomment_ids_count = count( $upcomment_ids );
					$index_upvoters = -1;
					for( $i = 0; $i < $upcomment_ids_count; $i++ ) {
						if ( $comment_id === $upcomment_ids[$i] ) {
							if ( 0 < $upvote ) {
								// upvote request, undo because this user has already upvoted this review earlier
								$undo_existing_cookie_vote = true;
							}
							$index_upvoters = $i;
							break;
						}
					}
					if( 0 <= $index_upvoters ) {
						array_splice( $upcomment_ids, $index_upvoters, 1 );
					}
				} else {
					$upcomment_ids = array();
				}
			} else {
				$upcomment_ids = array();
			}

			// check (via cookie) if this unregistered user has already downvoted this review
			if( isset( $_COOKIE['cr_question_downvote'] ) ) {
				$downcomment_ids = json_decode( $_COOKIE['cr_question_downvote'], true );
				if( is_array( $downcomment_ids ) ) {
					$downcomment_ids_count = count( $downcomment_ids );
					$index_downvoters = -1;
					for( $i = 0; $i < $downcomment_ids_count; $i++ ) {
						if ( $comment_id === $downcomment_ids[$i] ) {
							if ( 0 >= $upvote ) {
								// downvote request, undo because this user has already downvoted this review earlier
								$undo_existing_cookie_vote = true;
							}
							$index_downvoters = $i;
							break;
						}
					}
					if( 0 <= $index_downvoters ) {
						array_splice( $downcomment_ids, $index_downvoters, 1 );
					}
				} else {
					$downcomment_ids = array();
				}
			} else {
				$downcomment_ids = array();
			}

			$unregistered_upvoters = get_comment_meta( $comment_id, 'cr_question_unreg_upvoters', true );
			$unregistered_downvoters = get_comment_meta( $comment_id, 'cr_question_unreg_downvoters', true );

			// check if this unregistered user has already upvoted this review
			if( !empty( $unregistered_upvoters ) ) {
				$unregistered_upvoters = maybe_unserialize( $unregistered_upvoters );
				if( is_array( $unregistered_upvoters ) ) {
					$unregistered_upvoters_count = count( $unregistered_upvoters );
					$index_upvoters = -1;
					for($i = 0; $i < $unregistered_upvoters_count; $i++ ) {
						if ( $ip === $unregistered_upvoters[$i] ) {
							if ( 0 < $upvote ) {
								// upvote request, exit because this user has already upvoted this review earlier
								$undo_existing_ip_vote = true;
							}
							$index_upvoters = $i;
							break;
						}
					}
					if( 0 <= $index_upvoters ) {
						array_splice( $unregistered_upvoters, $index_upvoters, 1 );
					}
				} else {
					$unregistered_upvoters = array();
				}
			} else {
				$unregistered_upvoters = array();
			}

			// check if this unregistered user has already downvoted this review
			if( !empty( $unregistered_downvoters ) ) {
				$unregistered_downvoters = maybe_unserialize( $unregistered_downvoters );
				if( is_array( $unregistered_downvoters ) ) {
					$unregistered_downvoters_count = count( $unregistered_downvoters );
					$index_downvoters = -1;
					for($i = 0; $i < $unregistered_downvoters_count; $i++ ) {
						if ( $ip === $unregistered_downvoters[$i] ) {
							if ( 0 >= $upvote ) {
								// downvote request, exit because this user has already downvoted this review earlier
								$undo_existing_ip_vote = true;
							}
							$index_downvoters = $i;
							break;
						}
					}
					if( 0 <= $index_downvoters ) {
						array_splice( $unregistered_downvoters, $index_downvoters, 1 );
					}
				} else {
					$unregistered_downvoters = array();
				}
			} else {
				$unregistered_downvoters = array();
			}

			// update cookie arrays of unregistered upvoters and downvoters
			if ( ! $undo_existing_cookie_vote ) {
				if( 0 < $upvote ) {
					$upcomment_ids[] = $comment_id;
				} else {
					$downcomment_ids[] = $comment_id;
				}
			}
			if ( ! $undo_existing_ip_vote ) {
				if( 0 < $upvote ) {
					$unregistered_upvoters[] = $ip;
				} else {
					$unregistered_downvoters[] = $ip;
				}
			}
			setcookie( 'cr_question_upvote', json_encode( $upcomment_ids ), time() + 365*24*60*60, COOKIEPATH, COOKIE_DOMAIN );
			setcookie( 'cr_question_downvote', json_encode( $downcomment_ids ), time() + 365*24*60*60, COOKIEPATH, COOKIE_DOMAIN );
			update_comment_meta( $comment_id, 'cr_question_unreg_upvoters', $unregistered_upvoters );
			update_comment_meta( $comment_id, 'cr_question_unreg_downvoters', $unregistered_downvoters );
			$votes = $this->get_q_votes( $comment_id, true );
			$this->send_q_votes( $comment_id, $votes );
			// compatibility with W3 Total Cache plugin
			// clear DB cache to make sure that count of upvotes is immediately updated
			if( function_exists( 'w3tc_dbcache_flush' ) ) {
				w3tc_dbcache_flush();
			}
			wp_send_json( array( 'code' => 0, 'votes' => $votes ) );
		}

		// returns HTML with a list of questions and answers
		// requires an array of questions and answers as the input parameter
		public static function display_qna_list( $qna, $args ) {
			$template = wc_locate_template(
				'qna-list.php',
				'customer-reviews-woocommerce',
				__DIR__ . '/../../templates/'
			);
			$output = '';
			$date_format = get_option( 'date_format', 'F j, Y' );
			$cr_verified_label = get_option( 'ivole_verified_owner', '' );
			if( $cr_verified_label ) {
				if ( function_exists( 'pll__' ) ) {
					$cr_verified_label = esc_attr( pll__( $cr_verified_label ) );
				} else {
					$cr_verified_label = esc_attr( $cr_verified_label );
				}
			} else {
				$cr_verified_label = esc_attr__( 'verified owner', 'woocommerce' );
			}
			//
			$cr_recaptcha = '';
			$cr_qna_permissions = '';
			$cr_qna_login = '';
			$cr_permalink = '';
			$cr_post_id = 0;
			$cr_qna_checkbox = false;
			$cr_qna_checkbox_text = CR_Qna_Settings::get_default_qna_checkbox_text();
			if (
				$args &&
				is_array( $args )
			) {
				if ( isset( $args['recaptcha'] ) ) {
					$cr_recaptcha = $args['recaptcha'];
				}
				if ( isset( $args['permissions'] ) ) {
					$cr_qna_permissions = $args['permissions'];
				}
				if ( isset( $args['login'] ) ) {
					$cr_qna_login = $args['login'];
				}
				if ( isset( $args['permalink'] ) ) {
					$cr_permalink = $args['permalink'];
				}
				if ( isset( $args['post_id'] ) ) {
					$cr_post_id = $args['post_id'];
				}
				if ( isset( $args['checkbox'] ) ) {
					$cr_qna_checkbox = $args['checkbox'];
				}
				if ( isset( $args['chbx_text'] ) ) {
					$cr_qna_checkbox_text = $args['chbx_text'];
				}
			}
			//
			if ( self::is_captcha_enabled() ) {
				$captcha_settings = CR_Captcha::get_settings( CR_Captcha::CONTEXT_QNA );
				if ( CR_Captcha::TYPE_RECAPTCHA3 === $captcha_settings['type'] ) {
					$cr_recaptcha = $captcha_settings['site_key'];
				} else {
					$cr_recaptcha = '';
				}
			} else {
				$cr_recaptcha = '';
			}
			if ( ! $cr_qna_permissions || ! $cr_qna_login || ! $cr_qna_checkbox ) {
				$cr_qna_settings = CR_Qna_Settings::get_qna_settings();
				if ( $cr_qna_settings && is_array( $cr_qna_settings ) ) {
					if ( isset( $cr_qna_settings['qna_perm'] ) ) {
						$cr_qna_permissions = $cr_qna_settings['qna_perm'];
						$cr_qna_login = $cr_qna_settings['login'];
					}
					if ( isset( $cr_qna_settings['checkbox'] ) ) {
						$cr_qna_checkbox = $cr_qna_settings['checkbox'] ? true : false;
					}
					if ( isset( $cr_qna_settings['chbx_text'] ) ) {
						$cr_qna_checkbox_text = $cr_qna_settings['chbx_text'];
						$cr_qna_checkbox_text = wp_specialchars_decode( $cr_qna_checkbox_text, ENT_QUOTES );
					}
				}
			}
			ob_start();
			include( $template );
			$output = ob_get_clean();
			return $output;
		}

		public function show_more_qna() {
			$html = '';
			$page = 0;
			$last_page = false;
			if( isset( $_POST['productID'] ) ) {
				if( isset( $_POST['page'] ) ) {
					//search
					if( !empty( trim( $_POST['search'] ) ) ) {
						$this->search = sanitize_text_field( trim( $_POST['search'] ) );
					} else {
						$this->search = '';
					}
					$permalink = '';
					if ( isset( $_POST['permalink'] ) ) {
						$permalink = $_POST['permalink'];
					}
					$page = intval( $_POST['page'] ) + 1;
					$attributes = $_POST['cr_attributes'] ?? null;
					$per_page = self::DEFAULT_PER_PAGE;
					if ( isset( $attributes['show_more'] ) && '' !== $attributes['show_more'] ) {
						$per_page = $this->validate_per_page( $attributes['show_more'] );
						if ( false === $per_page ) {
							wp_send_json_error( __( 'Data validation error.', 'customer-reviews-woocommerce' ), 400 );
						}
					}
					$per_page = $this->get_per_page( $per_page );
					$args = $this->get_args( $attributes );
					if ( is_wp_error( $args ) ) {
						wp_send_json_error( $args->get_error_message(), 400 );
					}
					if ( ! $args ) {
						wp_send_json_error( __( 'Data validation error.', 'customer-reviews-woocommerce' ), 400 );
					}
					if ( 0 < strlen( $this->search ) ) {
						$qna = $this->get_search_qna( $args, $page, $per_page, $total_qna );
					} else {
						$qna = $this->get_qna( $args, $page, $per_page );
						$total_qna = $this->get_qna_count( $args );
					}
					$qna_count = count( $qna );
					if( 0 < $qna_count ) {
						$html = CR_Qna::display_qna_list(
							$qna,
							array( 'post_id' => $_POST['productID'], 'permalink' => $permalink )
						);
					}
					if( $total_qna <= $per_page * $page + $qna_count ) {
						$last_page = true;
					}
				}
			}
			wp_send_json( array(
				'page' => $page,
				'html' => $html,
				'last_page' => $last_page )
			);
		}

		public function show_qna_count( $located, $template_name, $args, $template_path, $default_path ) {
			if( 'single-product/rating.php' === $template_name ) {
				global $product;
				if( isset( $product ) ) {
					$template = wc_locate_template(
						'cr-rating.php',
						'customer-reviews-woocommerce',
						__DIR__ . '/../../templates/'
					);
					$located = $template;
				}
			}
			return $located;
		}

		public static function get_count_answered( $product_id ) {
			global $wpdb;
			// check cache
			$cache_key = 'cr_qna_answered_' . intval( $product_id );
			$count_answered = wp_cache_get( $cache_key, 'cr_qna' );
			// no cache
			if ( false === $count_answered ) {
				$query = $wpdb->prepare(
					"SELECT COUNT(DISTINCT cmt1.comment_ID) AS count
					FROM $wpdb->comments AS cmt1
					INNER JOIN $wpdb->comments AS cmt2 ON cmt1.comment_ID = cmt2.comment_parent
					WHERE cmt1.comment_approved = 1
					AND cmt1.comment_post_ID = %d
					AND cmt1.comment_parent = 0
					AND cmt1.comment_type = 'cr_qna'",
					$product_id
				);
				$count_answered = $wpdb->get_var( $query );
				if ( ! is_null( $count_answered ) ) {
					// set cache
					wp_cache_set( $cache_key, $count_answered, 'cr_qna', 3600 );
				}
			}
			return intval( $count_answered );
		}

		private function highlight_search_text( $text ) {

			$highlight = preg_quote( $this->search, '/' );

			$text = sanitize_textarea_field( $text );
			$text = esc_html( $text );
			$text = preg_replace( '/(' . $highlight . ')(?![^<>]*\/>)/iu', '<span class="cr-search-highlight">\0</span>', $text );

			return $text;
		}

		public static function is_captcha_enabled() {
			return CR_Captcha::is_enabled( CR_Captcha::CONTEXT_QNA );
		}

		public function is_comment_approved( $approved, $commentdata ) {
			if ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) {
				$approved = 1;
			} else {
				$approved = 0;
			}
			return $approved;
		}

		public function duplicate_message( $message ) {
			if ( $this->duplicate_answer ) {
				$message = __( 'A similar answer has already been provided. Please rephrase your answer.', 'customer-reviews-woocommerce' );
			} else {
				$message = __( 'A similar question has already been asked. Please rephrase your question.', 'customer-reviews-woocommerce' );
			}
			return $message;
		}

		private function get_args( $attributes = null ) {
			$args = array(
				'status' => 'approve',
				'type' => 'cr_qna',
				'post_type' => array(),
				'post__in' => array()
			);
			// search (restricted to public fields to prevent disclosure of emails and IP addresses)
			$args = CR_Utils::add_comment_search( $args, $this->search );

			if ( is_array( $attributes ) ) {
				if ( array_key_exists( 'users', $attributes ) ) {
					$users = is_string( $attributes['users'] ) ? trim( $attributes['users'] ) : null;
					if ( 'current' === $users ) {
						$user_id = get_current_user_id();
						if ( $user_id ) {
							$args['author__in'] = array( $user_id );
						}
					} elseif ( '' !== $users ) {
						$author_ids = filter_var(
							null === $users ? null : explode( ',', $users ),
							FILTER_VALIDATE_INT,
							array( 'flags' => FILTER_REQUIRE_ARRAY, 'options' => array( 'min_range' => 1 ) )
						);
						if ( false === $author_ids || in_array( false, $author_ids, true ) ) {
							return new WP_Error( 'cr_qna_invalid_users', __( 'The Q & A users parameter must be blank, "current", or a comma-separated list of WordPress user IDs.', 'customer-reviews-woocommerce' ) );
						}
						$args['author__in'] = array_values( array_unique( $author_ids ) );
					}
				}
				if( isset( $attributes['products'] ) ) {
					if( 'all' === $attributes['products'] ) {
						$args['post_type'][] = 'product';
					} elseif( is_array( $attributes['products'] ) ) {
						$args['post__in'] = array_merge( $args['post__in'], $attributes['products'] );
					}
				}
				if( isset( $attributes['shop'] ) ) {
					if( 'all' === $attributes['shop'] ) {
						$args['post_type'] = array_merge( $args['post_type'], array( 'post', 'page' ) );
					} elseif( is_array( $attributes['shop'] ) ) {
						$args['post__in'] = array_merge( $args['post__in'], $attributes['shop'] );
					}
				}
			}

			if( 0 === count( $args['post_type'] ) && 0 === count( $args['post__in'] ) ) {
				// get the current page / post / product ID
				$post_id = get_the_ID();
				if( !$post_id && isset( $_POST['productID'] ) ){
					$post_id = intval( $_POST['productID'] );
				}
				if( !$post_id ) {
					return false;
				}
				$args['post__in'][] = $post_id;
			}

			return $args;
		}

		public function qna_approved( $new_status, $old_status, $comment ) {
			if( 'cr_qna' === get_comment_type( $comment ) && 0 < $comment->comment_parent ) {
				if( $new_status != $old_status ) {
					if( 'approved' === $new_status ) {
						$language = NULL;
						// WPML integration
						if ( has_action( 'wpml_post_language_details' ) ) {
							$wpml_language = apply_filters( 'wpml_post_language_details', NULL, $comment->comment_post_ID );
							if ( $wpml_language && isset( $wpml_language['language_code'] ) ) {
								$language = $wpml_language['language_code'];
							}
						}
						//
						$qe = new CR_Qna_Email( 'qna_reply', $language );
						$qe->trigger_email( $comment->comment_parent, $comment->comment_author, $comment->comment_post_ID, $comment->comment_content, $comment->comment_ID );
					}
				}
			}
		}

		public function comment_post_qna( $comment_ID, $comment_approved, $commentdata ) {
			if( $commentdata && is_array( $commentdata ) ) {
				if( isset( $commentdata['comment_type'] ) && 'cr_qna' === $commentdata['comment_type'] ) {
					if( isset( $commentdata['comment_parent'] ) && 0 < $commentdata['comment_parent'] ) {
						if( 1 === $comment_approved ) {
							$language = NULL;
							// WPML integration
							if ( has_action( 'wpml_post_language_details' ) ) {
								$wpml_language = apply_filters( 'wpml_post_language_details', NULL, $commentdata['comment_post_ID'] );
								if ( $wpml_language && isset( $wpml_language['language_code'] ) ) {
									$language = $wpml_language['language_code'];
								}
							}
							//
							$qe = new CR_Qna_Email( 'qna_reply', $language );
							$qe->trigger_email( $commentdata['comment_parent'], wp_unslash( $commentdata['comment_author'] ), $commentdata['comment_post_ID'], wp_unslash( $commentdata['comment_content'] ), $comment_ID );
						}
					}
				}
			}
		}

		public function clear_qna_cache( $comment_id ) {
			if ( $comment_id ) {
				$cache_key = 'cr_qna_answered_' . intval( $comment_id );
				wp_cache_delete( $cache_key, 'cr_qna' );
			}
		}

	}

endif;
