Page({
  data: {
    loading: false,
    h5Url: '',
    debugInfo: '',
    hasPhoneNumber: false,
    showLogoFallback: false,
    checkingAuth: true, // 新增：控制是否正在检查授权状态
    webViewLoaded: false // 新增：用于跟踪web-view加载状态
  },
  
  onLoad: function() {
    const that = this;
    that.setData({
      loading: false,
      hasPhoneNumber: false,
      showLogoFallback: false,
      checkingAuth: true,
      webViewLoaded: false,
      // 更新logo路径调试信息
      debugInfo: '页面已加载，等待用户授权' + '\n尝试加载logo图片路径: /assets/images/arion_logo.png'
    });
    
    // 新增：检查用户是否已经授权过
    that.checkUserAuthStatus();
  },
  
  // 新增：检查用户授权状态的方法
  checkUserAuthStatus: function() {
    const that = this;
    
    wx.login({
      success(res) {
        if (res.code) {
          that.setData({
            debugInfo: that.data.debugInfo + '\nwx.login成功，获取到code用于检查授权状态: ' + res.code
          });
          
          // 发送code到后端检查是否已经有保存的手机号
          wx.request({
            url: 'https://wwx.arioncc.cn/arion_patient_agent/php/h5_select_patient/api/check_user_phone.php',
            method: 'GET',
            data: {
              code: res.code
            },
            success(response) {
              console.log('检查授权状态返回:', response);
              that.setData({
                debugInfo: that.data.debugInfo + '\n\n检查授权状态请求成功\n状态码: ' + response.statusCode + '\n返回数据: ' + JSON.stringify(response.data)
              });
              
              // 修改checkUserAuthStatus方法中的URL构建
              if (response.statusCode === 200 && response.data.hasPhone && response.data.phoneNumber) {
                // 用户已经授权过，直接使用保存的手机号
                const phoneNumber = response.data.phoneNumber;
                // 保存手机号以便后续使用
                that.setData({ phoneNumber: phoneNumber });
                // 正确编码URL参数
                const h5Url = `https://wwx.arioncc.cn/arion_patient_agent/php/h5_select_patient/index.html?phone=${encodeURIComponent(phoneNumber)}&platform=android&timestamp=${Date.now()}`;
                that.setData({
                  h5Url: h5Url,
                  loading: false,
                  hasPhoneNumber: true,
                  checkingAuth: false,
                  debugInfo: that.data.debugInfo + '\n检测到用户已授权过，直接使用保存的手机号: ' + phoneNumber + '\n构建H5 URL: ' + h5Url
                });
                
                // 添加加载超时监控
                that.webViewLoadTimer = setTimeout(() => {
                  if (!that.data.webViewLoaded) {
                    console.warn('web-view加载超时，尝试刷新');
                    that.setData({
                      debugInfo: that.data.debugInfo + '\n\nweb-view加载超时(10秒)，尝试刷新页面',
                      h5Url: h5Url + '&reload=' + Date.now() // 添加随机参数强制刷新
                    });
                  }
                }, 10000);
              } else {
                // 用户未授权过或授权信息未找到
                that.setData({
                  loading: false,
                  checkingAuth: false,
                  debugInfo: that.data.debugInfo + '\n用户未授权过手机号或授权信息未找到，需要重新授权'
                });
              }
            },
            fail(err) {
              console.error('检查授权状态请求失败:', err);
              that.setData({
                loading: false,
                checkingAuth: false,
                debugInfo: that.data.debugInfo + '\n\n检查授权状态请求失败\n错误信息: ' + JSON.stringify(err) + '\n将继续使用常规授权流程'
              });
            }
          });
        } else {
          that.setData({
            loading: false,
            checkingAuth: false,
            debugInfo: that.data.debugInfo + '\nwx.login失败: ' + res.errMsg + '\n将继续使用常规授权流程'
          });
        }
      }
    });
  },
  
  // 优化图片加载事件处理函数
  imageError: function(e) {
    console.error('图片加载失败:', e);
    this.setData({
      showLogoFallback: true, // 显示备用logo
      debugInfo: this.data.debugInfo + '\n图片加载失败: ' + JSON.stringify(e) + '\n已切换到备用文字logo'
    });
  },
  
  imageLoad: function(e) {
    console.log('图片加载成功:', e);
    this.setData({
      debugInfo: this.data.debugInfo + '\n图片加载成功'
    });
  },
  
  // 获取手机号授权
  getPhoneNumber: function(e) {
    const that = this;
    
    if (e.detail.errMsg === 'getPhoneNumber:ok') {
      that.setData({
        loading: true,
        debugInfo: that.data.debugInfo + '\n\n用户同意授权获取手机号'
      });
      
      // 先调用wx.login获取code
      wx.login({
        success(loginRes) {
          if (loginRes.code) {
            that.setData({
              debugInfo: that.data.debugInfo + '\nwx.login成功，获取到code: ' + loginRes.code
            });
            
            // 发送code和encryptedData到后端解密
            wx.request({
              url: 'https://wwx.arioncc.cn/arion_patient_agent/php/h5_select_patient/api/get_phone_number.php',
              method: 'POST',
              data: {
                code: loginRes.code,
                encryptedData: e.detail.encryptedData,
                iv: e.detail.iv
              },
              success(res) {
                console.log('获取手机号返回:', res);
                that.setData({
                  debugInfo: that.data.debugInfo + '\n\n获取手机号请求成功\n状态码: ' + res.statusCode + '\n返回数据: ' + JSON.stringify(res.data)
                });
                
                if (res.statusCode === 200 && res.data.phoneNumber) {
                  // 保存手机号
                  const phoneNumber = res.data.phoneNumber;
                  that.setData({ phoneNumber: phoneNumber });
                  
                  // 构建H5 URL并跳转到H5页面
                  // 正确编码URL参数
                  const h5Url = `https://wwx.arioncc.cn/arion_patient_agent/php/h5_select_patient/index.html?phone=${encodeURIComponent(phoneNumber)}&platform=android&timestamp=${Date.now()}`;
                  that.setData({
                    h5Url: h5Url,
                    loading: false,
                    hasPhoneNumber: true,
                    debugInfo: that.data.debugInfo + '\n成功获取手机号: ' + phoneNumber + '\n构建H5 URL: ' + h5Url
                  });
                  
                  // 添加加载超时监控
                  that.webViewLoadTimer = setTimeout(() => {
                    if (!that.data.webViewLoaded) {
                      console.warn('web-view加载超时，尝试刷新');
                      that.setData({
                        debugInfo: that.data.debugInfo + '\n\nweb-view加载超时(10秒)，尝试刷新页面',
                        h5Url: h5Url + '&reload=' + Date.now() // 添加随机参数强制刷新
                      });
                    }
                  }, 10000);
                } else {
                  // 获取手机号失败
                  that.setData({
                    loading: false,
                    debugInfo: that.data.debugInfo + '\n获取手机号失败: ' + (res.data.message || '未知错误')
                  });
                  wx.showToast({
                    title: '获取手机号失败，未知错误',
                    icon: 'none'
                  });
                }
              },
              fail(err) {
                console.error('获取手机号请求失败:', err);
                that.setData({
                  loading: false,
                  debugInfo: that.data.debugInfo + '\n\n获取手机号请求失败\n错误信息: ' + JSON.stringify(err)
                });
                wx.showToast({
                  title: '网络请求失败',
                  icon: 'none'
                });
              }
            });
          } else {
            console.error('wx.login失败:', loginRes);
            that.setData({
              loading: false,
              debugInfo: that.data.debugInfo + '\nwx.login失败: ' + loginRes.errMsg
            });
            wx.showToast({
              title: '登录失败，无法获取手机号',
              icon: 'none'
            });
          }
        },
        fail(err) {
          console.error('wx.login失败:', err);
          that.setData({
            loading: false,
            debugInfo: that.data.debugInfo + '\nwx.login失败: ' + err.errMsg
          });
          wx.showToast({
            title: '登录失败，无法获取手机号',
            icon: 'none'
          });
        }
      });
    } else {
      // 用户拒绝授权
      that.setData({
        debugInfo: that.data.debugInfo + '\n\n用户拒绝授权获取手机号'
      });
    }
  },
  
  // 增强web-view错误处理
  onWebViewError: function(e) {
    console.error('web-view加载错误:', JSON.stringify(e));
    this.setData({
      debugInfo: this.data.debugInfo + '\n\nweb-view加载错误\n错误码: ' + (e.detail.errCode || '未知') + '\n错误信息: ' + (e.detail.errMsg || '未知')
    });
    
    // 显示具体的错误信息给用户
    wx.showModal({
      title: '页面加载失败',
      content: '错误码: ' + (e.detail.errCode || '未知') + '\n' + (e.detail.errMsg || '无法加载页面，请检查网络或稍后再试'),
      showCancel: false,
      confirmText: '确定'
    });
  },
  
  // 增强web-view加载成功的日志
  onWebViewLoad: function(e) {
    console.log('web-view加载成功:', JSON.stringify(e));
    this.setData({
      webViewLoaded: true,
      debugInfo: this.data.debugInfo + '\n\nweb-view加载成功\n时间: ' + new Date().toLocaleString()
    });
    
    // 清除加载超时定时器
    if (this.webViewLoadTimer) {
      clearTimeout(this.webViewLoadTimer);
      this.webViewLoadTimer = null;
    }
    
    // 添加加载成功提示
    wx.showToast({
      title: '页面加载成功',
      icon: 'success',
      duration: 1500
    });
  },
  
  // 移除手动输入手机号的方法
  
  // 新增：处理来自H5页面的消息
  onWebViewMessage: function(e) {
    console.log('收到H5页面消息:', JSON.stringify(e));
    const data = e.detail.data[0];
    
    // 记录消息到调试信息
    this.setData({
      debugInfo: this.data.debugInfo + '\n\n收到H5消息:\n类型: ' + (data.type || '未知') + '\n内容: ' + JSON.stringify(data)
    });
    
    // 根据消息类型处理
    if (data.type === 'page_loaded') {
      wx.showToast({
        title: 'H5页面内部加载完成',
        icon: 'success',
        duration: 1500
      });
    } else if (data.type === 'error') {
      wx.showModal({
        title: 'H5页面错误',
        content: '错误信息: ' + (data.message || '未知'),
        showCancel: false
      });
    }
  }
});
